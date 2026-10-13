<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\JobPosition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveEnrollmentsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employeeUser;
    private Employee $employee;
    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $position = JobPosition::create(['department_id' => $department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);

        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'password']);
        $this->admin->assignRole('Admin');
        $this->employeeUser = User::create(['name' => 'Emp', 'email' => 'emp@example.com', 'password' => 'password']);
        $this->employeeUser->assignRole('Employee');
        $this->employee = Employee::create([
            'user_id' => $this->employeeUser->id,
            'department_id' => $department->id,
            'job_position_id' => $position->id,
            'employee_code' => 'EMP-001',
            'hire_date' => '2024-01-15',
            'status' => 'active',
        ]);
        $this->course = Course::create([
            'title' => 'Leadership',
            'description' => 'Description',
            'category' => 'Soft Skills',
            'duration_minutes' => 60,
            'is_published' => true,
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_archive_hides_enrollment_from_list_until_restored(): void
    {
        $enrollment = $this->enrollment();
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/learning/enrollments/{$enrollment->id}/archive", ['reason' => 'Enrolled by mistake'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/learning/enrollments')->assertJsonPath('total', 0);
        $this->withToken($token)->getJson('/api/learning/enrollments?archived=1')
            ->assertOk()->assertJsonPath('data.0.id', $enrollment->id);
        $this->withToken($token)->getJson('/api/learning/enrollments?archived=all')
            ->assertOk()->assertJsonPath('total', 1);

        $this->withToken($token)->postJson("/api/learning/enrollments/{$enrollment->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/learning/enrollments')->assertJsonPath('total', 1);
    }

    public function test_enrollment_hides_when_its_course_or_employee_is_archived(): void
    {
        $this->enrollment();
        $token = $this->admin->createToken('api')->plainTextToken;

        // Through the API, not model calls: the list is response-cached and only a write flushes it.
        $this->withToken($token)->postJson("/api/courses/{$this->course->id}/archive")->assertOk();
        $this->withToken($token)->getJson('/api/learning/enrollments')->assertJsonPath('total', 0);
        $this->withToken($token)->postJson("/api/courses/{$this->course->id}/restore")->assertOk();

        $this->withToken($token)->postJson("/api/employees/{$this->employee->id}/archive")->assertOk();
        $this->withToken($token)->getJson('/api/learning/enrollments')->assertJsonPath('total', 0);
        $this->withToken($token)->postJson("/api/employees/{$this->employee->id}/restore")->assertOk();

        $this->withToken($token)->getJson('/api/learning/enrollments')->assertJsonPath('total', 1);
    }

    public function test_roster_and_attendance_writes_under_an_archived_course(): void
    {
        $this->enrollment();
        $this->course->archive($this->admin);
        $token = $this->admin->createToken('api')->plainTextToken;

        // Reading the roster of an archived course is a 404 like the course itself.
        $this->withToken($token)
            ->getJson("/api/learning/courses/{$this->course->id}/enrollments")
            ->assertNotFound();
        $this->withToken($token)
            ->getJson("/api/learning/courses/{$this->course->id}/attendance")
            ->assertNotFound();

        // Logging attendance under it writes rows, so that is a 422 instead.
        $this->withToken($token)
            ->postJson("/api/learning/courses/{$this->course->id}/attendance", [
                'session_date' => '2026-10-09',
                'records' => [['employee_id' => $this->employee->id, 'status' => 'present']],
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'This course is archived.');
    }

    public function test_enrolling_an_archived_employee_is_rejected(): void
    {
        $this->employee->archive($this->admin);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/learning/enroll', [
                'employee_id' => $this->employee->id,
                'course_id' => $this->course->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'This employee is archived.');
    }

    public function test_employee_cannot_archive_or_restore_enrollments(): void
    {
        $enrollment = $this->enrollment();
        $token = $this->employeeUser->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/learning/enrollments/{$enrollment->id}/archive")->assertForbidden();

        $enrollment->archive($this->admin);
        $this->withToken($token)->postJson("/api/learning/enrollments/{$enrollment->id}/restore")->assertForbidden();
    }

    private function enrollment(): Enrollment
    {
        return Enrollment::create([
            'employee_id' => $this->employee->id,
            'course_id' => $this->course->id,
            'status' => 'enrolled',
            'enrolled_at' => now(),
        ]);
    }
}
