<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseAttendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\JobPosition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CourseAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Employee $alice;
    private Employee $bob;
    private Employee $outsider;
    private Course $course;
    private string $url;

    protected function setUp(): void
    {
        parent::setUp();

        // Noon at the office on 10 October (04:00 UTC).
        $this->travelTo('2026-10-10 04:00:00');

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $position = JobPosition::create(['department_id' => $department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');

        [$this->alice, $this->bob, $this->outsider] = collect(['Alice Reyes', 'Bob Cruz', 'Cara Lim'])->map(function (string $name, int $index) use ($department, $position) {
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

        $this->course = Course::create([
            'title' => 'Workplace Safety', 'description' => '', 'category' => 'Compliance', 'is_published' => true, 'created_by' => $this->admin->id,
            'start_date' => '2026-10-01', 'end_date' => '2026-10-31', 'session_start_time' => '09:00', 'session_end_time' => '11:00',
        ]);
        foreach ([$this->alice, $this->bob] as $employee) {
            Enrollment::create(['employee_id' => $employee->id, 'course_id' => $this->course->id, 'status' => 'enrolled', 'enrolled_at' => now()]);
        }

        $this->url = '/api/learning/courses/'.$this->course->id.'/attendance';
    }

    public function test_admin_logs_and_corrects_the_attendance_of_a_daily_session(): void
    {
        $this->as($this->admin)->getJson($this->url)
            ->assertOk()
            ->assertJsonPath('employees.*.name', ['Alice Reyes', 'Bob Cruz'])
            ->assertJsonCount(0, 'records');

        $this->as($this->admin)->postJson($this->url, ['session_date' => '2026-10-09', 'records' => [
            ['employee_id' => $this->alice->id, 'status' => 'present'],
            ['employee_id' => $this->bob->id, 'status' => 'absent'],
        ]])->assertOk()->assertJsonPath('recorded', 2);

        // Logging the same session again corrects it instead of adding rows.
        $this->as($this->admin)->postJson($this->url, ['session_date' => '2026-10-09', 'records' => [
            ['employee_id' => $this->bob->id, 'status' => 'late'],
        ]])->assertOk();
        // Today's session can be logged too.
        $this->as($this->admin)->postJson($this->url, ['session_date' => '2026-10-10', 'records' => [
            ['employee_id' => $this->alice->id, 'status' => 'excused'],
        ]])->assertOk();

        $this->assertSame(3, CourseAttendance::count());
        $records = collect($this->as($this->admin)->getJson($this->url)->assertOk()->json('records'));
        $this->assertSame('late', $records->first(fn ($r) => $r['employee_id'] === $this->bob->id && $r['session_date'] === '2026-10-09')['status']);

        // The enrolled-employees list carries the totals for the summary.
        $this->as($this->admin)->getJson('/api/learning/courses/'.$this->course->id.'/enrollments')
            ->assertOk()
            ->assertJsonPath('sessions_logged', 2)
            ->assertJsonPath('enrollments.0.sessions_attended', 1)
            ->assertJsonPath('enrollments.1.sessions_attended', 1);
    }

    public function test_only_real_sessions_and_enrolled_employees_can_be_logged(): void
    {
        $present = fn (Employee $employee) => [['employee_id' => $employee->id, 'status' => 'present']];

        // Tomorrow, before the course, and after it.
        foreach (['2026-10-11', '2026-09-30', '2026-11-01'] as $date) {
            $this->as($this->admin)->postJson($this->url, ['session_date' => $date, 'records' => $present($this->alice)])->assertStatus(422);
        }
        // Not enrolled, and a status that does not exist.
        $this->as($this->admin)->postJson($this->url, ['session_date' => '2026-10-09', 'records' => $present($this->outsider)])->assertStatus(422);
        $this->as($this->admin)->postJson($this->url, ['session_date' => '2026-10-09', 'records' => [['employee_id' => $this->alice->id, 'status' => 'asleep']]])->assertStatus(422);

        $this->assertSame(0, CourseAttendance::count());
    }

    public function test_employees_cannot_read_or_log_course_attendance(): void
    {
        $this->as($this->alice->user)->getJson($this->url)->assertForbidden();
        $this->as($this->alice->user)->postJson($this->url, ['session_date' => '2026-10-09', 'records' => [['employee_id' => $this->alice->id, 'status' => 'present']]])->assertForbidden();
    }

    private function as(User $user): static
    {
        // The guard caches the user of the previous request.
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user);
    }
}
