<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\Notification;
use App\Models\Training;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TrainingCertificateTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Employee $alice;
    private Employee $bob;
    private Training $training;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $position = JobPosition::create(['department_id' => $department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');

        [$this->alice, $this->bob] = collect(['Alice Reyes', 'Bob Cruz'])->map(function (string $name, int $index) use ($department, $position) {
            $user = User::factory()->create(['name' => $name]);
            $user->assignRole('Employee');

            return Employee::create([
                'user_id' => $user->id,
                'department_id' => $department->id,
                'job_position_id' => $position->id,
                'employee_code' => 'EMP-00'.($index + 1),
                'hire_date' => now()->toDateString(),
                'status' => 'active',
            ]);
        })->all();

        $this->training = Training::create(['title' => 'Workplace Safety', 'description' => '', 'trainer' => 'Sarah Johnson', 'location' => 'Room A', 'is_mandatory' => true]);
    }

    public function test_a_certificate_is_granted_by_an_admin_after_the_session_ends(): void
    {
        $session = $this->trainingSession();
        $attendanceId = $this->mark($session, $this->alice, 'present')->assertCreated()->json('id');
        $certificate = '/api/training-attendance/'.$attendanceId.'/certificate';

        // Attending makes Alice eligible. Nothing is issued and she cannot issue it herself.
        $this->as($this->alice->user)->getJson($certificate)->assertNotFound();
        $this->as($this->alice->user)->postJson($certificate)->assertForbidden();
        $this->assertSame(0, Notification::where('type', 'certificate_earned')->count());

        $this->as($this->admin)->postJson($certificate)->assertOk();

        $this->as($this->alice->user)->getJson($certificate)
            ->assertOk()
            ->assertJsonPath('certificate_number', sprintf('AN-T-2026-%06d', $attendanceId))
            ->assertJsonPath('employee_name', 'Alice Reyes')
            ->assertJsonPath('course_title', 'Workplace Safety')
            ->assertJsonPath('trainer', 'Sarah Johnson')
            ->assertJsonPath('duration_minutes', 180)
            ->assertJsonPath('completed_at', '2026-03-10T12:00:00.000000Z');
        $this->assertSame([$this->alice->user_id], Notification::where('type', 'certificate_earned')->pluck('user_id')->all());

        // Granting again keeps the first grant and does not notify twice.
        $grantedAt = Attendance::find($attendanceId)->certificate_granted_at;
        $this->as($this->admin)->postJson($certificate)->assertOk();
        $this->assertEquals($grantedAt, Attendance::find($attendanceId)->certificate_granted_at);
        $this->assertSame(1, Notification::where('type', 'certificate_earned')->count());

        $this->as($this->admin)->deleteJson($certificate)->assertOk();
        $this->as($this->alice->user)->getJson($certificate)->assertNotFound();
    }

    public function test_nobody_can_be_certified_before_the_end_date_or_without_attending(): void
    {
        $running = $this->trainingSession('ongoing', now()->addDays(10));
        $ended = $this->trainingSession();
        $cancelled = $this->trainingSession('cancelled');

        $early = $this->mark($running, $this->alice, 'present')->json('id');
        $absent = $this->mark($ended, $this->bob, 'absent')->json('id');
        $called_off = $this->mark($cancelled, $this->alice, 'present')->json('id');

        foreach ([$early, $absent, $called_off] as $attendanceId) {
            $this->as($this->admin)->postJson('/api/training-attendance/'.$attendanceId.'/certificate')->assertStatus(422);
        }
        $this->assertSame(0, Attendance::whereNotNull('certificate_granted_at')->count());

        // The same attendance becomes grantable the moment the session's end has passed.
        $this->travelTo(now()->addDays(11));
        $this->as($this->admin)->postJson('/api/training-attendance/'.$early.'/certificate')->assertOk();
    }

    public function test_marking_someone_absent_takes_their_certificate_back(): void
    {
        $session = $this->trainingSession();
        $attendanceId = $this->mark($session, $this->alice, 'present')->json('id');
        $this->as($this->admin)->postJson('/api/training-attendance/'.$attendanceId.'/certificate')->assertOk();

        // Present to late still counts as attended, so the certificate stays.
        $this->mark($session, $this->alice, 'late')->assertCreated();
        $this->assertNotNull(Attendance::find($attendanceId)->certificate_granted_at);

        $this->mark($session, $this->alice, 'absent')->assertCreated();
        $this->assertNull(Attendance::find($attendanceId)->certificate_granted_at);
        $this->as($this->alice->user)->getJson('/api/training-attendance/'.$attendanceId.'/certificate')->assertNotFound();
    }

    public function test_only_the_attendee_or_an_admin_can_open_a_certificate(): void
    {
        $session = $this->trainingSession();
        $aliceAttendance = $this->mark($session, $this->alice, 'present')->json('id');
        $this->as($this->admin)->postJson('/api/training-attendance/'.$aliceAttendance.'/certificate')->assertOk();

        $this->as($this->bob->user)->getJson('/api/training-attendance/'.$aliceAttendance.'/certificate')->assertForbidden();
        $this->as($this->bob->user)->deleteJson('/api/training-attendance/'.$aliceAttendance.'/certificate')->assertForbidden();
        $this->as($this->admin)->getJson('/api/training-attendance/'.$aliceAttendance.'/certificate')
            ->assertOk()
            ->assertJsonPath('employee_name', 'Alice Reyes');
    }

    public function test_my_certificates_lists_only_what_was_granted(): void
    {
        $first = $this->trainingSession();
        $second = $this->trainingSession();
        $granted = $this->mark($first, $this->alice, 'late')->json('id');
        // Eligible, but the Admin has not granted this one.
        $this->mark($second, $this->alice, 'present');
        $this->mark($first, $this->bob, 'present');
        $this->as($this->admin)->postJson('/api/training-attendance/'.$granted.'/certificate')->assertOk();

        $this->as($this->alice->user)->getJson('/api/training-certificates')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.attendance_id', $granted)
            ->assertJsonPath('0.training_title', 'Workplace Safety')
            ->assertJsonPath('0.certificate_number', sprintf('AN-T-2026-%06d', $granted));

        $this->as($this->bob->user)->getJson('/api/training-certificates')->assertOk()->assertJsonCount(0);
        // An admin without an employee profile simply has none of their own.
        $this->as($this->admin)->getJson('/api/training-certificates')->assertOk()->assertJsonCount(0);
    }

    public function test_a_session_spanning_several_days_can_be_added_with_no_capacity(): void
    {
        $this->travelTo('2026-10-10 00:00:00');

        // What the form sends: exact instants, and null for a capacity left empty.
        $sessionId = $this->as($this->admin)->postJson('/api/trainings/'.$this->training->id.'/sessions', [
            'start_time' => '2026-10-01T01:00:00.000Z',
            'end_time' => '2026-11-01T09:00:00.000Z',
            'capacity' => null,
            'status' => 'ongoing',
        ])->assertCreated()->assertJsonPath('capacity', 0)->assertJsonPath('has_ended', false)->json('id');

        $this->as($this->admin)->putJson('/api/trainings/'.$this->training->id.'/sessions/'.$sessionId, ['capacity' => null])
            ->assertOk()
            ->assertJsonPath('end_time', '2026-11-01T09:00:00.000000Z');
        $this->as($this->admin)->postJson('/api/trainings/'.$this->training->id.'/sessions', ['start_time' => '2026-11-01T09:00:00.000Z', 'end_time' => '2026-10-01T01:00:00.000Z'])
            ->assertStatus(422);
    }

    public function test_training_list_carries_attendees_and_stays_current(): void
    {
        $session = $this->trainingSession('scheduled');

        $this->as($this->admin)->getJson('/api/trainings')
            ->assertOk()
            ->assertJsonCount(0, 'data.0.sessions.0.attendances');

        $this->mark($session, $this->alice, 'present')->assertCreated();
        $this->as($this->admin)->putJson('/api/training-sessions/'.$session->id, ['status' => 'completed'])->assertOk();

        // The list is response-cached; both changes must show without waiting for it to expire.
        $this->as($this->admin)->getJson('/api/trainings')
            ->assertOk()
            ->assertJsonPath('data.0.sessions.0.status', 'completed')
            // Tells the page that certificates for this session can now be granted.
            ->assertJsonPath('data.0.sessions.0.has_ended', true)
            ->assertJsonPath('data.0.sessions.0.attendances.0.status', 'present')
            ->assertJsonPath('data.0.sessions.0.attendances.0.certificate_granted_at', null)
            ->assertJsonPath('data.0.sessions.0.attendances.0.employee.user.name', 'Alice Reyes');
    }

    /** A session that ended in March unless another end is given. */
    private function trainingSession(string $status = 'completed', $end = '2026-03-10 12:00:00'): TrainingSession
    {
        return TrainingSession::create([
            'training_id' => $this->training->id,
            'start_time' => '2026-03-10 09:00:00',
            'end_time' => $end,
            'capacity' => 20,
            'status' => $status,
        ]);
    }

    private function mark(TrainingSession $session, Employee $employee, string $status)
    {
        return $this->as($this->admin)->postJson('/api/training-sessions/'.$session->id.'/attendance', [
            'employee_id' => $employee->id,
            'status' => $status,
        ]);
    }

    /**
     * The guard remembers the first authenticated user for the rest of a
     * test, so drop it before a request made as someone else.
     */
    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('api')->plainTextToken);
    }
}
