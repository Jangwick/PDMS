<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseAttendance;
use App\Models\CourseModule;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\JobPosition;
use App\Models\Lesson;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CourseCertificateTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Employee $alice;
    private Employee $bob;
    private Course $course;
    private array $lessons;
    private Enrollment $enrollment;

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

        [$this->course, $this->lessons] = $this->courseWithLessons('Workplace Safety', 2);
        $this->enrollment = Enrollment::create(['employee_id' => $this->alice->id, 'course_id' => $this->course->id, 'status' => 'enrolled', 'enrolled_at' => now()]);
    }

    public function test_completing_the_course_makes_it_eligible_and_an_admin_grants_the_certificate(): void
    {
        $certificateUrl = '/api/learning/enrollments/'.$this->enrollment->id.'/certificate';

        // Not completed yet: nothing to grant.
        $this->complete($this->alice->user, $this->lessons[0])->assertCreated();
        $this->assertSame('in_progress', $this->enrollment->fresh()->status);
        $this->as($this->admin)->postJson($certificateUrl)->assertUnprocessable();

        $this->travelTo('2026-03-15 10:00:00');
        $this->complete($this->alice->user, $this->lessons[1])->assertCreated();
        $this->assertSame('completed', $this->enrollment->fresh()->status);
        $this->assertSame(1, Notification::where('type', 'course_completed')->count());

        // Completed, but the certificate waits for the Admin's decision.
        $this->as($this->alice->user)->getJson($certificateUrl)->assertNotFound();
        $this->as($this->alice->user)->postJson($certificateUrl)->assertForbidden();

        $this->travelTo('2026-03-20 09:00:00');
        $this->as($this->admin)->postJson($certificateUrl)
            ->assertOk()
            ->assertJsonPath('certificate_granted_at', '2026-03-20T09:00:00.000000Z')
            ->assertJsonPath('certificate_granted_by', $this->admin->id);

        $this->as($this->alice->user)->getJson($certificateUrl)
            ->assertOk()
            ->assertJsonPath('certificate_number', sprintf('AN-2026-%06d', $this->enrollment->id))
            ->assertJsonPath('employee_name', 'Alice Reyes')
            ->assertJsonPath('course_title', 'Workplace Safety')
            ->assertJsonPath('completed_at', '2026-03-15T10:00:00.000000Z');

        $earned = Notification::where('type', 'certificate_earned');
        $this->assertSame([$this->alice->user_id], $earned->pluck('user_id')->all());

        // Granting again, or re-marking a lesson later, changes nothing and stays quiet.
        $this->travelTo('2027-01-01 09:00:00');
        $this->as($this->admin)->postJson($certificateUrl)->assertOk()->assertJsonPath('certificate_granted_at', '2026-03-20T09:00:00.000000Z');
        $this->complete($this->alice->user, $this->lessons[0])->assertCreated();
        $this->as($this->alice->user)->getJson($certificateUrl)
            ->assertOk()
            ->assertJsonPath('completed_at', '2026-03-15T10:00:00.000000Z');
        $this->assertSame(1, $earned->count());

        // The employee's own list shows it straight away.
        $this->as($this->alice->user)->getJson('/api/learning/enrollments')
            ->assertOk()
            ->assertJsonPath('data.0.certificate_granted_at', '2026-03-20T09:00:00.000000Z');

        $this->as($this->bob->user)->deleteJson($certificateUrl)->assertForbidden();
        $this->as($this->admin)->deleteJson($certificateUrl)->assertOk()->assertJsonPath('certificate_granted_at', null);
        $this->as($this->alice->user)->getJson($certificateUrl)->assertNotFound();
    }

    public function test_admin_sees_everyone_enrolled_in_a_course_with_their_progress(): void
    {
        $this->travelTo('2026-04-01 08:00:00');
        $bobs = Enrollment::create(['employee_id' => $this->bob->id, 'course_id' => $this->course->id, 'status' => 'completed', 'enrolled_at' => $this->enrollment->enrolled_at->addMinute(), 'completed_at' => now()]);
        $this->complete($this->alice->user, $this->lessons[0])->assertCreated();
        $this->as($this->admin)->postJson('/api/learning/enrollments/'.$bobs->id.'/certificate')->assertOk();

        $url = '/api/learning/courses/'.$this->course->id.'/enrollments';

        $this->as($this->admin)->getJson($url)
            ->assertOk()
            ->assertJsonPath('course.title', 'Workplace Safety')
            ->assertJsonPath('total_lessons', 2)
            ->assertJsonCount(2, 'enrollments')
            ->assertJsonPath('enrollments.0.employee_name', 'Alice Reyes')
            ->assertJsonPath('enrollments.0.status', 'in_progress')
            ->assertJsonPath('enrollments.0.completed_lessons', 1)
            ->assertJsonPath('enrollments.0.progress_percent', 50)
            ->assertJsonPath('enrollments.0.certificate_granted_at', null)
            ->assertJsonPath('enrollments.1.employee_name', 'Bob Cruz')
            ->assertJsonPath('enrollments.1.progress_percent', 100)
            ->assertJsonPath('enrollments.1.certificate_granted_at', '2026-04-01T08:00:00.000000Z');

        // The list of who is enrolled is for Admins only.
        $this->as($this->alice->user)->getJson($url)->assertForbidden();
    }

    public function test_only_the_learner_or_an_admin_can_progress_or_view_an_enrollment(): void
    {
        $certificateUrl = '/api/learning/enrollments/'.$this->enrollment->id.'/certificate';

        $this->complete($this->bob->user, $this->lessons[0])->assertForbidden();
        $this->as($this->bob->user)->getJson('/api/learning/progress?enrollment_id='.$this->enrollment->id)->assertForbidden();
        $this->assertDatabaseCount('progress', 0);

        $this->complete($this->admin, $this->lessons[0])->assertCreated();
        $this->complete($this->alice->user, $this->lessons[1])->assertCreated();
        $this->as($this->admin)->postJson($certificateUrl)->assertOk();

        $this->as($this->bob->user)->getJson($certificateUrl)->assertForbidden();
        $this->as($this->admin)->getJson($certificateUrl)->assertOk()->assertJsonPath('employee_name', 'Alice Reyes');
        $this->as($this->alice->user)->getJson('/api/learning/progress?enrollment_id='.$this->enrollment->id)
            ->assertOk()
            ->assertJsonPath('progress_percent', 100);
    }

    public function test_lessons_of_another_course_and_dropped_enrollments_do_not_count(): void
    {
        [, $otherLessons] = $this->courseWithLessons('Unrelated Course', 3);

        foreach ($otherLessons as $lesson) {
            $this->complete($this->alice->user, $lesson)->assertUnprocessable();
        }
        $this->assertSame('enrolled', $this->enrollment->fresh()->status);
        $this->assertDatabaseCount('progress', 0);

        $this->enrollment->update(['status' => 'dropped']);
        $this->complete($this->alice->user, $this->lessons[0])->assertUnprocessable();
    }

    public function test_employee_lists_only_their_own_enrollments(): void
    {
        Enrollment::create(['employee_id' => $this->bob->id, 'course_id' => $this->course->id, 'status' => 'completed', 'enrolled_at' => now(), 'completed_at' => now()]);

        $this->as($this->alice->user)->getJson('/api/learning/enrollments')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.employee_id', $this->alice->id)
            ->assertJsonPath('summary.total', 1);

        // Asking for a colleague by id still returns nothing of theirs.
        $this->as($this->alice->user)->getJson('/api/learning/enrollments?employee_id='.$this->bob->id)
            ->assertOk()
            ->assertJsonPath('total', 0);

        $this->as($this->admin)->getJson('/api/learning/enrollments')->assertOk()->assertJsonPath('total', 2);
    }

    public function test_a_course_with_an_end_date_can_only_be_certified_after_it(): void
    {
        $this->travelTo('2026-10-10 09:00:00');
        $courseUrl = '/api/courses/'.$this->course->id;
        $certificateUrl = '/api/learning/enrollments/'.$this->enrollment->id.'/certificate';

        // 1 October to 1 November, with a session from 09:00 to 11:00 every day.
        $this->as($this->admin)->putJson($courseUrl, ['start_date' => '2026-10-01', 'end_date' => '2026-11-01', 'session_start_time' => '09:00', 'session_end_time' => '11:00'])
            ->assertOk()
            ->assertJsonPath('start_date', '2026-10-01')
            ->assertJsonPath('end_date', '2026-11-01')
            // Nobody types the duration: it is the length of the daily session.
            ->assertJsonPath('duration_minutes', 120)
            ->assertJsonPath('has_ended', false);
        $this->as($this->admin)->putJson($courseUrl, ['start_date' => '2026-10-05', 'end_date' => '2026-10-01'])->assertStatus(422);
        $this->as($this->admin)->putJson($courseUrl, ['session_start_time' => '11:00', 'session_end_time' => '09:00'])->assertStatus(422);

        $this->complete($this->alice->user, $this->lessons[0])->assertCreated();
        $this->complete($this->alice->user, $this->lessons[1])->assertCreated();
        $this->assertSame('completed', $this->enrollment->fresh()->status);

        // Completed, but the course is still running.
        $this->as($this->admin)->postJson($certificateUrl)
            ->assertStatus(422)
            ->assertJsonPath('message', 'No certificate yet: the course runs until November 1, 2026.');

        // On the end date, 10:00 at the office (02:00 UTC): the last session is still running.
        $this->travelTo('2026-11-01 02:00:00');
        $this->as($this->admin)->postJson($certificateUrl)->assertStatus(422);

        // 11:30 at the office: the last session is over, so the course has ended.
        $this->travelTo('2026-11-01 03:30:00');
        $rosterUrl = '/api/learning/courses/'.$this->course->id.'/enrollments';
        $this->as($this->admin)->getJson($rosterUrl)
            ->assertOk()
            ->assertJsonPath('course.has_ended', true)
            ->assertJsonPath('course.end_date', '2026-11-01');

        // With no time slot the course runs to the end of that day.
        $this->as($this->admin)->putJson($courseUrl, ['session_start_time' => null, 'session_end_time' => null])->assertOk();
        $this->as($this->admin)->getJson($rosterUrl)->assertJsonPath('course.has_ended', false);
        $this->as($this->admin)->postJson($certificateUrl)->assertStatus(422);

        // The course is over and every lesson is done, but no session was attended.
        $this->travelTo('2026-11-01 16:30:00');
        $this->as($this->admin)->postJson($certificateUrl)
            ->assertStatus(422)
            ->assertJsonPath('message', 'No certificate yet: attended 0 of 32 sessions.');

        // Present or late on 31 of the 32 days, absent on the last: still one short.
        $days = collect(range(0, 31))->map(fn (int $offset) => \Illuminate\Support\Carbon::parse('2026-10-01')->addDays($offset)->toDateString());
        foreach ($days as $index => $day) {
            CourseAttendance::create(['course_id' => $this->course->id, 'employee_id' => $this->alice->id, 'session_date' => $day, 'status' => $index === 31 ? 'absent' : ($index % 2 ? 'late' : 'present'), 'recorded_by' => $this->admin->id]);
        }
        $this->as($this->admin)->getJson($rosterUrl)
            ->assertJsonPath('sessions_total', 32)
            ->assertJsonPath('enrollments.0.sessions_attended', 31)
            ->assertJsonPath('enrollments.0.certificate_blocker', 'attended 31 of 32 sessions.');
        $this->as($this->admin)->postJson($certificateUrl)->assertStatus(422);

        CourseAttendance::where('session_date', '2026-11-01')->update(['status' => 'present']);
        $this->as($this->admin)->getJson($rosterUrl)->assertJsonPath('enrollments.0.certificate_blocker', null);
        $this->as($this->admin)->postJson($certificateUrl)->assertOk();
        // The certificate states all 32 daily sessions of two hours, not one of them.
        $this->as($this->alice->user)->getJson($certificateUrl)->assertOk()->assertJsonPath('duration_minutes', 3840);
    }

    public function test_a_dated_course_without_lessons_is_finished_by_attending_every_session(): void
    {
        $this->travelTo('2026-10-03 09:00:00');
        $course = Course::create(['title' => 'Fire drill', 'description' => '', 'category' => 'Compliance', 'is_published' => true, 'created_by' => $this->admin->id, 'start_date' => '2026-10-02', 'end_date' => '2026-10-02']);
        $enrollment = Enrollment::create(['employee_id' => $this->bob->id, 'course_id' => $course->id, 'status' => 'enrolled', 'enrolled_at' => now()]);
        $certificateUrl = '/api/learning/enrollments/'.$enrollment->id.'/certificate';

        $this->as($this->admin)->postJson($certificateUrl)
            ->assertStatus(422)
            ->assertJsonPath('message', 'No certificate yet: attended 0 of 1 session.');

        CourseAttendance::create(['course_id' => $course->id, 'employee_id' => $this->bob->id, 'session_date' => '2026-10-02', 'status' => 'present', 'recorded_by' => $this->admin->id]);
        $this->as($this->admin)->getJson('/api/learning/courses/'.$course->id.'/enrollments')->assertJsonPath('enrollments.0.certificate_blocker', null);

        // Granting is what completes a course that has nothing else to complete.
        $this->as($this->admin)->postJson($certificateUrl)->assertOk()->assertJsonPath('status', 'completed');
        $this->as($this->bob->user)->getJson($certificateUrl)->assertOk()->assertJsonPath('course_title', 'Fire drill');
    }

    private function complete(User $user, Lesson $lesson)
    {
        return $this->as($user)->postJson('/api/learning/complete-lesson', [
            'enrollment_id' => $this->enrollment->id,
            'lesson_id' => $lesson->id,
        ]);
    }

    private function courseWithLessons(string $title, int $lessonCount): array
    {
        $course = Course::create(['title' => $title, 'description' => '', 'category' => 'Compliance', 'duration_minutes' => 90, 'is_published' => true, 'created_by' => $this->admin->id]);
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Module', 'order_index' => 1]);
        $lessons = [];
        for ($index = 1; $index <= $lessonCount; $index++) {
            $lessons[] = Lesson::create(['course_module_id' => $module->id, 'title' => 'Lesson '.$index, 'order_index' => $index]);
        }

        return [$course, $lessons];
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
