<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\JobPosition;
use App\Models\Lesson;
use App\Models\Progress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LearningManagementTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;
    private JobPosition $position;
    private User $manager;
    private User $employeeUser;
    private Employee $owner;
    private Employee $otherEmployee;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->manager = $this->userWithRole('Admin', 'manager@pdms.ph');
        $this->owner = $this->employee('Learning Owner', 'owner@pdms.ph', 'EMP-001');
        $this->otherEmployee = $this->employee('Other Employee', 'other@pdms.ph', 'EMP-002');
    }

    public function test_manager_can_list_and_filter_courses_with_summary(): void
    {
        $this->course('Leadership', true);
        $this->course('Compliance', true);
        $this->course('Draft Course', false);

        $this->withToken($this->manager->createToken('api')->plainTextToken)
            ->getJson('/api/courses?is_published=1')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.published', 2)
            ->assertJsonPath('summary.drafts', 0);
    }

    public function test_employee_can_view_courses_but_cannot_create(): void
    {
        $this->course('Leadership', true);
        $token = $this->owner->user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/courses')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->withToken($token)
            ->postJson('/api/courses', ['title' => 'Unauthorized'])
            ->assertForbidden();
    }

    public function test_manager_can_manage_modules_and_lessons(): void
    {
        $course = $this->course('Leadership', true);
        $token = $this->manager->createToken('api')->plainTextToken;

        $moduleResponse = $this->withToken($token)
            ->postJson("/api/courses/{$course->id}/modules", ['title' => 'Module 1'])
            ->assertCreated()
            ->assertJsonPath('title', 'Module 1');

        $module = CourseModule::where('course_id', $course->id)->first();
        $this->withToken($token)
            ->postJson("/api/courses/{$course->id}/modules/{$module->id}/lessons", ['title' => 'Lesson 1'])
            ->assertCreated()
            ->assertJsonPath('title', 'Lesson 1');
    }

    public function test_admin_adds_files_and_video_links_to_a_module_and_learners_download_them(): void
    {
        $course = $this->course('Leadership', true);
        $this->withToken($this->manager->createToken('api')->plainTextToken);

        // Nobody types a position: each new module goes to the end.
        $first = $this->postJson("/api/courses/{$course->id}/modules", ['title' => 'Basics'])->assertCreated()->assertJsonPath('order_index', 1)->json('id');
        $this->postJson("/api/courses/{$course->id}/modules", ['title' => 'Practice'])->assertCreated()->assertJsonPath('order_index', 2);
        $url = "/api/courses/{$course->id}/modules/{$first}/materials";

        $fileId = $this->post($url, ['file' => UploadedFile::fake()->createWithContent('Safety handbook.pdf', "%PDF-1.4\nhandbook")], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('type', 'file')
            ->assertJsonPath('title', 'Safety handbook.pdf')
            ->assertJsonMissingPath('content')
            ->json('id');
        $this->postJson($url, ['url' => 'https://www.youtube.com/watch?v=abc123'])
            ->assertCreated()
            ->assertJsonPath('type', 'link')
            ->assertJsonPath('title', 'www.youtube.com');

        // A page the browser would run, a script link and an oversized file are all refused.
        $this->post($url, ['file' => UploadedFile::fake()->createWithContent('page.html', '<html><script>alert(1)</script></html>')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->postJson($url, ['url' => 'javascript:alert(1)'])->assertUnprocessable();
        $this->post($url, ['file' => UploadedFile::fake()->create('big.pdf', 5000, 'application/pdf')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->postJson($url, [])->assertUnprocessable();

        // The course carries the list of materials, never the file contents.
        $materials = $this->getJson("/api/courses/{$course->id}")->assertOk()->json('modules.0.materials');
        $this->assertSame(['file', 'link'], array_column($materials, 'type'));
        $this->assertArrayNotHasKey('content', $materials[0]);

        // An employee can download it but not add or remove one.
        $this->app['auth']->forgetGuards();
        $this->withToken($this->owner->user->createToken('api')->plainTextToken);
        $download = $this->get("/api/learning/materials/{$fileId}/download")->assertOk();
        $this->assertSame("%PDF-1.4\nhandbook", $download->getContent());
        $this->assertSame("attachment; filename=Safety_handbook.pdf; filename*=utf-8''Safety%20handbook.pdf", $download->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $download->headers->get('X-Content-Type-Options'));
        $this->postJson($url, ['url' => 'https://example.com/video'])->assertForbidden();
        $this->postJson("{$url}/{$fileId}/archive")->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withToken($this->manager->createToken('api')->plainTextToken);
        // Removing a material is archiving it now; an archived material no longer downloads.
        $this->postJson("{$url}/{$fileId}/archive")->assertOk();
        $this->getJson("/api/learning/materials/{$fileId}/download")->assertNotFound();
    }

    public function test_manager_can_enroll_and_view_enrollments(): void
    {
        $course = $this->course('Leadership', true);
        $token = $this->manager->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/learning/enroll', [
                'employee_id' => $this->owner->id,
                'course_id' => $course->id,
            ])
            ->assertCreated()
            ->assertJsonPath('status', 'enrolled');

        $this->withToken($token)
            ->getJson('/api/learning/enrollments')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.enrolled', 1);
    }

    public function test_employee_can_self_enroll_in_published_course_only(): void
    {
        $published = $this->course('Leadership', true);
        $draft = $this->course('Unreleased', false);

        $token = $this->owner->user->createToken('api')->plainTextToken;

        // Course-only body: the server fills in the caller's own employee.
        $this->withToken($token)
            ->postJson('/api/learning/enroll', ['course_id' => $published->id])
            ->assertCreated()
            ->assertJsonPath('employee_id', $this->owner->id)
            ->assertJsonPath('status', 'enrolled');

        // Drafts stay Admin-only.
        $this->withToken($token)
            ->postJson('/api/learning/enroll', ['course_id' => $draft->id])
            ->assertForbidden();

        // And an employee still cannot enroll a colleague.
        $this->withToken($token)
            ->postJson('/api/learning/enroll', [
                'employee_id' => $this->otherEmployee->id,
                'course_id' => $published->id,
            ])
            ->assertForbidden();
    }

    public function test_zero_lesson_course_completes_itself_on_view(): void
    {
        $course = $this->course('Orientation', true);
        $token = $this->manager->createToken('api')->plainTextToken;

        $enrollmentId = $this->withToken($token)
            ->postJson('/api/learning/enroll', [
                'employee_id' => $this->owner->id,
                'course_id' => $course->id,
            ])->assertCreated()->json('id');

        // Nothing to finish: reading progress completes the enrollment at 100%.
        $this->withToken($token)
            ->getJson('/api/learning/progress?enrollment_id='.$enrollmentId)
            ->assertOk()
            ->assertJsonPath('enrollment.status', 'completed')
            ->assertJsonPath('total_lessons', 0)
            ->assertJsonPath('completed_lessons', 0)
            ->assertJsonPath('progress_percent', 100);
    }

    public function test_progress_percent_is_capped_at_100(): void
    {
        $course = $this->course('Compliance', true);
        $token = $this->manager->createToken('api')->plainTextToken;

        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Module', 'order_index' => 1]);
        $kept = Lesson::create(['course_module_id' => $module->id, 'title' => 'Kept', 'order_index' => 1]);
        $archivedLesson = Lesson::create(['course_module_id' => $module->id, 'title' => 'Gone', 'order_index' => 2]);

        // A dropped enrollment keeps its lesson records: two completed rows stay
        // after one lesson is archived — more completions than the course holds.
        $enrollment = Enrollment::create([
            'employee_id' => $this->owner->id,
            'course_id' => $course->id,
            'status' => 'dropped',
            'enrolled_at' => now(),
        ]);
        foreach ([$kept, $archivedLesson] as $lesson) {
            Progress::create([
                'enrollment_id' => $enrollment->id,
                'lesson_id' => $lesson->id,
                'is_completed' => true,
                'completed_at' => now(),
            ]);
        }
        $archivedLesson->archive($this->manager);

        $this->withToken($token)
            ->getJson('/api/learning/progress?enrollment_id='.$enrollment->id)
            ->assertOk()
            ->assertJsonPath('enrollment.status', 'dropped')
            ->assertJsonPath('total_lessons', 1)
            ->assertJsonPath('completed_lessons', 2)
            ->assertJsonPath('progress_percent', 100);
    }

    public function test_employee_can_view_learning_courses(): void
    {
        $this->course('Leadership', true);
        $this->course('Draft', false);

        $this->withToken($this->owner->user->createToken('api')->plainTextToken)
            ->getJson('/api/learning/courses')
            ->assertOk()
            ->assertJsonPath('total', 1);
    }

    private function userWithRole(string $role, string $email): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->assignRole($role);

        return $user;
    }

    private function employee(string $name, string $email, string $code): Employee
    {
        $user = $this->userWithRole('Employee', $email);
        $user->update(['name' => $name]);

        return Employee::create([
            'user_id' => $user->id,
            'department_id' => $this->department->id,
            'job_position_id' => $this->position->id,
            'employee_code' => $code,
            'hire_date' => '2024-01-15',
            'status' => 'active',
        ]);
    }

    private function course(string $title, bool $isPublished): Course
    {
        return Course::create([
            'title' => $title,
            'description' => 'Description for '.$title,
            'category' => 'Soft Skills',
            'duration_minutes' => 60,
            'is_published' => $isPublished,
            'created_by' => $this->manager->id,
        ]);
    }
}
