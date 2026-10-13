<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Department;
use App\Models\Employee;
use App\Models\ExamAttempt;
use App\Models\JobPosition;
use App\Models\TrainerProfile;
use App\Models\Training;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TrainerManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $trainerUser;
    private User $otherTrainerUser;
    private TrainerProfile $trainer;
    private Department $department;
    private JobPosition $position;
    private Employee $trainee;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin', 'Trainer'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->admin = User::factory()->create(['email' => 'admin@example.com']);
        $this->admin->assignRole('Admin');

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);

        $this->trainerUser = User::factory()->create(['name' => 'Trainer One', 'email' => 'trainer@example.com']);
        $this->trainerUser->assignRole('Trainer');
        $this->trainer = TrainerProfile::create(['user_id' => $this->trainerUser->id, 'is_external' => false]);

        $this->otherTrainerUser = User::factory()->create(['name' => 'Trainer Two', 'email' => 'trainer2@example.com']);
        $this->otherTrainerUser->assignRole('Trainer');
        TrainerProfile::create(['user_id' => $this->otherTrainerUser->id, 'is_external' => true]);

        $traineeUser = User::factory()->create(['name' => 'Trainee', 'email' => 'trainee@example.com']);
        $traineeUser->assignRole('Employee');
        $this->trainee = Employee::create([
            'user_id' => $traineeUser->id,
            'department_id' => $this->department->id,
            'job_position_id' => $this->position->id,
            'employee_code' => 'EMP-001',
            'hire_date' => '2024-01-15',
            'status' => 'active',
        ]);
    }

    // ---- Admin CRUD on /trainers ----

    public function test_admin_can_list_create_show_and_update_trainers(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/trainers')
            ->assertOk()->assertJsonCount(2, 'data');

        $this->withToken($token)->getJson('/api/trainers?search=trainer2')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user.email', 'trainer2@example.com');

        // Create account + profile in one call: no password → generated temporary one.
        $created = $this->withToken($token)->postJson('/api/trainers', [
            'name' => 'New Trainer',
            'email' => 'newtrainer@example.com',
            'employee_id' => $this->trainee->id,
            'specializations' => ['Safety', 'Onboarding'],
            'certifications' => ['CTT+'],
            'bio' => 'Internal trainer.',
            'years_experience' => 8,
        ])->assertCreated()
            ->assertJsonPath('user.email', 'newtrainer@example.com')
            ->assertJsonPath('user.roles.0.name', 'Trainer')
            ->assertJsonPath('trainer_profile.employee_id', $this->trainee->id)
            ->assertJsonPath('trainer_profile.specializations.0', 'Safety')
            ->assertJsonStructure(['temporary_password']);

        $user = User::where('email', 'newtrainer@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole('Trainer'));
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check($created->json('temporary_password'), $user->password));

        // Show answers the profile plus the trainings/courses assigned to it.
        $profileId = $created->json('trainer_profile.id');
        $this->withToken($token)->getJson("/api/trainers/{$this->trainer->id}")
            ->assertOk()
            ->assertJsonPath('user.email', 'trainer@example.com')
            ->assertJsonStructure(['trainings', 'courses']);

        $this->withToken($token)->putJson("/api/trainers/{$profileId}", [
            'name' => 'Renamed Trainer',
            'bio' => 'Updated bio.',
            'is_external' => true,
        ])->assertOk()
            ->assertJsonPath('bio', 'Updated bio.')
            ->assertJsonPath('is_external', true)
            ->assertJsonPath('user.name', 'Renamed Trainer');
    }

    public function test_trainer_store_with_a_given_password_validates_the_policy(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson('/api/trainers', [
            'name' => 'Weak Pass',
            'email' => 'weaktrainer@example.com',
            'password' => 'weaktrainer@example.com',
            'password_confirmation' => 'weaktrainer@example.com',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password']);
        $this->assertDatabaseMissing('users', ['email' => 'weaktrainer@example.com']);

        $response = $this->withToken($token)->postJson('/api/trainers', [
            'name' => 'Set Pass',
            'email' => 'settrainer@example.com',
            'password' => 'Tricky!Passphrase9',
            'password_confirmation' => 'Tricky!Passphrase9',
        ])->assertCreated();
        $this->assertArrayNotHasKey('temporary_password', $response->json());

        $user = User::where('email', 'settrainer@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('Tricky!Passphrase9', $user->password));
        $this->assertFalse($user->must_change_password);
    }

    public function test_trainer_archive_and_restore(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/trainers/{$this->trainer->id}/archive")->assertOk();
        $this->withToken($token)->getJson('/api/trainers')->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson('/api/trainers?archived=1')
            ->assertOk()->assertJsonPath('data.0.id', $this->trainer->id);

        $this->withToken($token)->postJson("/api/trainers/{$this->trainer->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/trainers')->assertJsonCount(2, 'data');
    }

    // ---- Trainer scoping ----

    public function test_trainer_sees_only_own_trainings_and_courses(): void
    {
        $own = $this->training('Own Training', $this->trainerUser);
        $other = $this->training('Other Training', $this->otherTrainerUser);
        $ownCourse = $this->course('Own Course', $this->trainerUser);
        $otherCourse = $this->course('Other Course', $this->otherTrainerUser);
        $token = $this->trainerUser->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/trainings')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id)
            ->assertJsonPath('summary.total', 1);

        $this->withToken($token)->getJson("/api/trainings/{$own->id}")->assertOk();
        $this->withToken($token)->getJson("/api/trainings/{$other->id}")->assertNotFound();
        $this->withToken($token)->getJson("/api/trainings/{$other->id}/sessions")->assertNotFound();

        $this->withToken($token)->getJson('/api/courses')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownCourse->id)
            ->assertJsonPath('summary.total', 1);

        $this->withToken($token)->getJson("/api/courses/{$ownCourse->id}")->assertOk();
        $this->withToken($token)->getJson("/api/courses/{$otherCourse->id}")->assertNotFound();
        $this->withToken($token)->getJson("/api/courses/{$otherCourse->id}/modules")->assertNotFound();
    }

    public function test_trainer_writes_on_own_assignments_only(): void
    {
        $own = $this->training('Own Training', $this->trainerUser);
        $other = $this->training('Other Training', $this->otherTrainerUser);
        $ownCourse = $this->course('Own Course', $this->trainerUser);
        $otherCourse = $this->course('Other Course', $this->otherTrainerUser);
        $token = $this->trainerUser->createToken('api')->plainTextToken;

        // Edit own training/course — but a passed trainer_id is ignored.
        $this->withToken($token)->putJson("/api/trainings/{$own->id}", [
            'title' => 'Own Training v2',
            'trainer_id' => $this->otherTrainerUser->id,
        ])->assertOk()->assertJsonPath('title', 'Own Training v2');
        $this->assertSame($this->trainerUser->id, $own->fresh()->trainer_id);

        $this->withToken($token)->putJson("/api/trainings/{$other->id}", ['title' => 'Nope'])->assertForbidden();
        $this->withToken($token)->putJson("/api/courses/{$otherCourse->id}", ['title' => 'Nope'])->assertForbidden();

        $this->withToken($token)->putJson("/api/courses/{$ownCourse->id}", [
            'title' => 'Own Course v2',
            'trainer_id' => $this->otherTrainerUser->id,
        ])->assertOk()->assertJsonPath('title', 'Own Course v2');
        $this->assertSame($this->trainerUser->id, $ownCourse->fresh()->trainer_id);

        // Modules, lessons and materials of their own course.
        $module = $this->withToken($token)->postJson("/api/courses/{$ownCourse->id}/modules", ['title' => 'Module 1'])
            ->assertCreated()->json('id');
        $this->withToken($token)->postJson("/api/courses/{$otherCourse->id}/modules", ['title' => 'Nope'])->assertForbidden();

        $this->withToken($token)->postJson("/api/courses/{$ownCourse->id}/modules/{$module}/lessons", ['title' => 'Lesson 1'])
            ->assertCreated();
        $otherModule = CourseModule::create(['course_id' => $otherCourse->id, 'title' => 'Other Module', 'order_index' => 1]);
        $this->withToken($token)->postJson("/api/courses/{$otherCourse->id}/modules/{$otherModule->id}/lessons", ['title' => 'Nope'])->assertForbidden();

        $this->withToken($token)->postJson("/api/courses/{$ownCourse->id}/modules/{$module}/materials", [
            'url' => 'https://www.youtube.com/watch?v=abc123',
        ])->assertCreated();
        $this->withToken($token)->postJson("/api/courses/{$otherCourse->id}/modules/{$otherModule->id}/materials", [
            'url' => 'https://www.youtube.com/watch?v=abc123',
        ])->assertForbidden();
    }

    public function test_trainer_marks_attendance_on_own_sessions_only(): void
    {
        $own = $this->training('Own Training', $this->trainerUser);
        $other = $this->training('Other Training', $this->otherTrainerUser);
        $ownSession = $this->trainingSession($own);
        $otherSession = $this->trainingSession($other);
        $token = $this->trainerUser->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/training-sessions/{$ownSession->id}/attendance", [
            'employee_id' => $this->trainee->id,
            'status' => 'present',
        ])->assertCreated()->assertJsonPath('status', 'present');

        $this->withToken($token)->postJson("/api/training-sessions/{$otherSession->id}/attendance", [
            'employee_id' => $this->trainee->id,
            'status' => 'present',
        ])->assertForbidden();

        // Read surfaces: only own sessions, with the full attendee list on them.
        $this->withToken($token)->getJson('/api/training-sessions')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ownSession->id)
            ->assertJsonPath('data.0.attendances.0.employee_id', $this->trainee->id);

        $this->withToken($token)->getJson("/api/training-sessions/{$ownSession->id}/attendees")
            ->assertOk()->assertJsonCount(1);
        $this->withToken($token)->getJson("/api/training-sessions/{$otherSession->id}")->assertNotFound();
        $this->withToken($token)->getJson("/api/training-sessions/{$otherSession->id}/attendees")->assertNotFound();
    }

    public function test_trainer_cannot_reach_admin_or_creation_endpoints(): void
    {
        $own = $this->training('Own Training', $this->trainerUser);
        $ownCourse = $this->course('Own Course', $this->trainerUser);
        $token = $this->trainerUser->createToken('api')->plainTextToken;

        // Trainer management and user management are Admin surfaces.
        $this->withToken($token)->getJson('/api/trainers')->assertForbidden();
        $this->withToken($token)->postJson('/api/trainers', ['name' => 'X', 'email' => 'x@example.com'])->assertForbidden();
        $this->withToken($token)->getJson("/api/trainers/{$this->trainer->id}")->assertForbidden();
        $this->withToken($token)->getJson('/api/users')->assertForbidden();
        $this->withToken($token)->getJson('/api/audit-logs')->assertForbidden();

        // No creating or archiving trainings/courses, no session creation.
        $this->withToken($token)->postJson('/api/trainings', ['title' => 'Nope'])->assertForbidden();
        $this->withToken($token)->postJson('/api/courses', ['title' => 'Nope'])->assertForbidden();
        $this->withToken($token)->postJson("/api/trainings/{$own->id}/archive")->assertForbidden();
        $this->withToken($token)->postJson("/api/courses/{$ownCourse->id}/archive")->assertForbidden();
        $this->withToken($token)->postJson("/api/trainings/{$own->id}/sessions", [
            'start_time' => now()->toDateTimeString(),
            'end_time' => now()->addHour()->toDateTimeString(),
        ])->assertForbidden();
    }

    public function test_admin_can_assign_trainer_id_but_employee_cannot_use_trainer_writes(): void
    {
        $training = $this->training('Some Training', null);
        $course = $this->course('Some Course', null);
        $adminToken = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($adminToken)->putJson("/api/trainings/{$training->id}", [
            'trainer_id' => $this->trainerUser->id,
        ])->assertOk()->assertJsonPath('trainer_id', $this->trainerUser->id);

        $this->withToken($adminToken)->putJson("/api/courses/{$course->id}", [
            'trainer_id' => $this->trainerUser->id,
        ])->assertOk()->assertJsonPath('trainer_id', $this->trainerUser->id);

        // An employee cannot use any of the trainer write surfaces.
        // The guard caches the user of the previous request — reset it before
        // acting as a different user inside one test.
        $this->app['auth']->forgetGuards();
        $employeeToken = $this->trainee->user->createToken('api')->plainTextToken;
        $this->withToken($employeeToken)->putJson("/api/trainings/{$training->id}", ['title' => 'Nope'])->assertForbidden();
        $this->withToken($employeeToken)->postJson("/api/courses/{$course->id}/modules", ['title' => 'Nope'])->assertForbidden();
    }

    // ---- /me endpoints ----

    public function test_my_schedule_lists_own_sessions_and_exports_csv(): void
    {
        $own = $this->training('Own Training', $this->trainerUser);
        $other = $this->training('Other Training', $this->otherTrainerUser);
        $this->trainingSession($own);
        $this->trainingSession($other);
        $this->course('Dated Course', $this->trainerUser)->update([
            'start_date' => '2026-11-02',
            'end_date' => '2026-11-06',
            'session_start_time' => '09:00',
            'session_end_time' => '11:00',
        ]);
        $token = $this->trainerUser->createToken('api')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/trainers/me/schedule')->assertOk();
        $entries = collect($response->json());
        $this->assertCount(2, $entries);
        $this->assertSame(['course', 'training'], $entries->pluck('type')->sort()->values()->all());
        $this->assertSame('Own Training', $entries->firstWhere('type', 'training')['title']);

        $csv = $this->withToken($token)->get('/api/trainers/me/schedule?format=csv')
            ->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $content = $csv->streamedContent();
        $this->assertStringContainsString('Training/Course', $content);
        $this->assertStringContainsString('Own Training', $content);
        $this->assertStringContainsString('Dated Course', $content);
        $this->assertStringNotContainsString('Other Training', $content);
    }

    public function test_my_dashboard_shape_and_counts(): void
    {
        $own = $this->training('Own Training', $this->trainerUser);
        $other = $this->training('Other Training', $this->otherTrainerUser);
        // 10:00 in the office time zone — inside "today" whenever the test runs.
        $todayTen = \Illuminate\Support\Carbon::now(config('app.business_timezone'))->startOfDay()->addHours(10);
        TrainingSession::create([
            'training_id' => $own->id,
            'start_time' => $todayTen,
            'end_time' => $todayTen->copy()->addHours(2),
            'capacity' => 10,
            'status' => 'scheduled',
        ]);
        TrainingSession::create([
            'training_id' => $other->id,
            'start_time' => $todayTen,
            'end_time' => $todayTen->copy()->addHours(2),
            'capacity' => 10,
            'status' => 'scheduled',
        ]);

        $exam = $own->exams()->create(['title' => 'Quiz', 'passing_percent' => 70, 'is_published' => true]);
        $otherExam = $other->exams()->create(['title' => 'Other Quiz', 'passing_percent' => 70]);
        ExamAttempt::create(['exam_id' => $exam->id, 'employee_id' => $this->trainee->id, 'attempt_no' => 1, 'started_at' => now(), 'status' => 'submitted']);
        ExamAttempt::create(['exam_id' => $exam->id, 'employee_id' => $this->trainee->id, 'attempt_no' => 2, 'started_at' => now(), 'status' => 'graded', 'passed' => true]);
        ExamAttempt::create(['exam_id' => $exam->id, 'employee_id' => $this->trainee->id, 'attempt_no' => 3, 'started_at' => now(), 'status' => 'graded', 'passed' => false]);
        ExamAttempt::create(['exam_id' => $otherExam->id, 'employee_id' => $this->trainee->id, 'attempt_no' => 1, 'started_at' => now(), 'status' => 'submitted']);

        $token = $this->trainerUser->createToken('api')->plainTextToken;
        $this->withToken($token)->getJson('/api/trainers/me/dashboard')
            ->assertOk()
            ->assertJsonStructure(['today_sessions', 'week_sessions', 'trainees_to_grade', 'pass_rates'])
            ->assertJsonCount(1, 'today_sessions')
            ->assertJsonCount(1, 'week_sessions')
            ->assertJsonPath('today_sessions.0.title', 'Own Training')
            ->assertJsonPath('trainees_to_grade', 1)
            ->assertJsonPath('pass_rates.0.title', 'Own Training')
            ->assertJsonPath('pass_rates.0.graded', 2)
            ->assertJsonPath('pass_rates.0.passed', 1)
            ->assertJsonPath('pass_rates.0.rate', 50);
    }

    public function test_me_endpoints_require_the_trainer_role(): void
    {
        $adminToken = $this->admin->createToken('api')->plainTextToken;
        $this->withToken($adminToken)->getJson('/api/trainers/me/schedule')->assertForbidden();
        $this->withToken($adminToken)->getJson('/api/trainers/me/dashboard')->assertForbidden();

        $this->app['auth']->forgetGuards();
        $employeeToken = $this->trainee->user->createToken('api')->plainTextToken;
        $this->withToken($employeeToken)->getJson('/api/trainers/me/schedule')->assertForbidden();
    }

    // ---- Employees list ----

    public function test_employees_index_is_names_only_for_trainers(): void
    {
        $trainerToken = $this->trainerUser->createToken('api')->plainTextToken;
        $adminToken = $this->admin->createToken('api')->plainTextToken;

        $response = $this->withToken($trainerToken)->getJson('/api/employees')->assertOk();
        $row = collect($response->json('data'))->firstWhere('id', $this->trainee->id);
        $this->assertSame(['id', 'employee_code', 'name'], array_keys($row));
        $this->assertSame('Trainee', $row['name']);

        // The guard caches the user of the previous request — reset it before
        // acting as a different user inside one test.
        $this->app['auth']->forgetGuards();
        $this->withToken($adminToken)->getJson('/api/employees')
            ->assertOk()
            ->assertJsonPath('data.0.department_id', $this->department->id)
            ->assertJsonStructure(['summary']);

        // The detail view stays Admin/owner territory.
        $this->app['auth']->forgetGuards();
        $this->withToken($trainerToken)->getJson("/api/employees/{$this->trainee->id}")->assertForbidden();
    }

    private function training(string $title, ?User $trainer): Training
    {
        return Training::create([
            'title' => $title,
            'description' => 'Description for '.$title,
            'trainer' => 'Trainer',
            'trainer_id' => $trainer?->id,
            'location' => 'HQ',
            'is_mandatory' => false,
        ]);
    }

    private function course(string $title, ?User $trainer): Course
    {
        return Course::create([
            'title' => $title,
            'description' => 'Description for '.$title,
            'category' => 'Soft Skills',
            'duration_minutes' => 60,
            'is_published' => true,
            'created_by' => $this->admin->id,
            'trainer_id' => $trainer?->id,
        ]);
    }

    private function trainingSession(Training $training): TrainingSession
    {
        return TrainingSession::create([
            'training_id' => $training->id,
            'start_time' => now()->addDay(),
            'end_time' => now()->addDay()->addHour(),
            'capacity' => 20,
            'status' => 'scheduled',
        ]);
    }
}
