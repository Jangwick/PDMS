<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\Lesson;
use App\Models\ModuleMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveCoursesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employeeUser;
    private Employee $employee;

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
    }

    public function test_archive_hides_course_from_list_and_show_until_restored(): void
    {
        $course = $this->course('Leadership');
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/courses/{$course->id}/archive", ['reason' => 'Outdated content'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/courses')->assertJsonPath('total', 0);
        $this->withToken($token)->getJson("/api/courses/{$course->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/courses?archived=1')
            ->assertOk()->assertJsonPath('data.0.id', $course->id);
        $this->withToken($token)->getJson('/api/courses?archived=all')
            ->assertOk()->assertJsonPath('total', 1);

        $this->withToken($token)->postJson("/api/courses/{$course->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/courses')->assertJsonPath('total', 1);
    }

    public function test_archived_course_cannot_be_updated(): void
    {
        $course = $this->course('Leadership');
        $course->archive($this->admin);

        $this->withToken($this->admin->createToken('api')->plainTextToken)
            ->putJson("/api/courses/{$course->id}", ['title' => 'Renamed'])
            ->assertNotFound();
    }

    public function test_employee_cannot_archive_or_restore_courses(): void
    {
        $course = $this->course('Leadership');
        $token = $this->employeeUser->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/courses/{$course->id}/archive")->assertForbidden();

        $course->archive($this->admin);
        $this->withToken($token)->postJson("/api/courses/{$course->id}/restore")->assertForbidden();
    }

    public function test_archived_course_hides_its_modules_and_refuses_new_ones(): void
    {
        $course = $this->course('Leadership');
        $module = $this->module($course);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/courses/{$course->id}/archive")->assertOk();

        // The course itself is gone from route binding, so its module list is a 404.
        $this->withToken($token)->getJson("/api/courses/{$course->id}/modules")->assertNotFound();
        // But adding a child to it is a 422: the row exists, it is just archived.
        $this->withToken($token)
            ->postJson("/api/courses/{$course->id}/modules", ['title' => 'New module'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'This course is archived.');
        $this->assertSame(1, CourseModule::count());
        $this->assertNotNull($module);
    }

    public function test_nested_archive_and_restore_of_module_lesson_and_material(): void
    {
        $course = $this->course('Leadership');
        $module = $this->module($course);
        $lesson = Lesson::create(['course_module_id' => $module->id, 'title' => 'Lesson 1', 'order_index' => 0, 'duration_minutes' => 10]);
        $material = ModuleMaterial::create([
            'course_module_id' => $module->id,
            'type' => 'link',
            'title' => 'Video',
            'url' => 'https://www.youtube.com/watch?v=abc123',
            'created_by' => $this->admin->id,
        ]);
        $token = $this->admin->createToken('api')->plainTextToken;
        $base = "/api/courses/{$course->id}/modules/{$module->id}";

        // Archiving a module drops it from the course's module list; restoring brings it back.
        $this->withToken($token)->postJson("{$base}/archive", ['reason' => 'Rework'])->assertOk();
        $this->withToken($token)->getJson("/api/courses/{$course->id}/modules")->assertOk()->assertJsonCount(0);
        // An archived module cannot take new lessons either.
        $this->withToken($token)->postJson("{$base}/lessons", ['title' => 'Extra'])
            ->assertStatus(422)->assertJsonPath('message', 'This module is archived.');
        $this->withToken($token)->postJson("{$base}/restore")->assertOk();
        $this->withToken($token)->getJson("/api/courses/{$course->id}/modules")->assertJsonCount(1);

        // Lessons and materials archive and restore through their nested routes.
        $this->withToken($token)->postJson("{$base}/lessons/{$lesson->id}/archive")->assertOk();
        $this->withToken($token)->getJson("{$base}/lessons")->assertJsonCount(0);
        $this->withToken($token)->postJson("{$base}/lessons/{$lesson->id}/restore")->assertOk();
        $this->withToken($token)->getJson("{$base}/lessons")->assertJsonCount(1);

        $this->withToken($token)->postJson("{$base}/materials/{$material->id}/archive")->assertOk();
        $this->withToken($token)->getJson("/api/learning/materials/{$material->id}/download")->assertNotFound();
        $this->withToken($token)->postJson("{$base}/materials/{$material->id}/restore")->assertOk();

        // A child outside the URL's chain is a 404, not an archive of the wrong row.
        $other = $this->module($this->course('Other'));
        $this->withToken($token)->postJson("/api/courses/{$course->id}/modules/{$other->id}/archive")->assertNotFound();
    }

    public function test_enrolling_in_an_archived_course_is_rejected(): void
    {
        $course = $this->course('Leadership');
        $course->archive($this->admin);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/learning/enroll', [
                'employee_id' => $this->employee->id,
                'course_id' => $course->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'This course is archived.');
    }

    private function course(string $title): Course
    {
        return Course::create([
            'title' => $title,
            'description' => 'Description for '.$title,
            'category' => 'Soft Skills',
            'duration_minutes' => 60,
            'is_published' => true,
            'created_by' => $this->admin->id,
        ]);
    }

    private function module(Course $course): CourseModule
    {
        return CourseModule::create(['course_id' => $course->id, 'title' => 'Module 1', 'order_index' => 1]);
    }
}
