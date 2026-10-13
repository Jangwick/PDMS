<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\Goal;
use App\Models\JobPosition;
use App\Models\PerformanceCycle;
use App\Models\PerformanceReview;
use App\Models\Recognition;
use App\Models\RecognitionCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;
    private JobPosition $position;
    private User $manager;
    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->manager = $this->userWithRole('Admin', 'manager@pdms.ph');
        $this->employee = $this->employee('Employee', 'employee@pdms.ph', 'EMP-001');

        Goal::create(['employee_id' => $this->employee->id, 'manager_id' => $this->manager->id, 'created_by' => $this->manager->id, 'title' => 'Goal 1', 'status' => 'active', 'description' => 'Desc', 'due_date' => '2026-12-31']);
        $cycle = PerformanceCycle::create(['name' => 'Q1 2026', 'title' => 'Q1 2026', 'created_by' => $this->manager->id, 'start_date' => '2026-01-01', 'end_date' => '2026-03-31', 'status' => 'active']);
        PerformanceReview::create(['performance_cycle_id' => $cycle->id, 'employee_id' => $this->employee->id, 'manager_id' => $this->manager->id, 'status' => 'completed', 'overall_score' => 88.5, 'summary' => 'Great performance.']);
        $category = RecognitionCategory::create(['name' => 'Teamwork', 'points' => 5]);
        Recognition::create(['from_employee_id' => $this->employee->id, 'to_employee_id' => $this->employee->id, 'recognition_category_id' => $category->id, 'title' => 'Nice', 'status' => 'approved', 'points' => 5, 'recognized_at' => now()]);

        $course = Course::create(['title' => 'Leadership 101', 'description' => 'Leadership basics', 'category' => 'Leadership', 'duration_minutes' => 120, 'is_published' => true, 'created_by' => $this->manager->id]);
        Enrollment::create(['employee_id' => $this->employee->id, 'course_id' => $course->id, 'status' => 'enrolled', 'enrolled_at' => now()]);
    }

    public function test_dashboard_returns_counts_and_recent_activities(): void
    {
        $token = $this->manager->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/reports/dashboard')
            ->assertOk()
            ->assertJsonPath('counts.employees', 1)
            ->assertJsonPath('counts.goals', 1)
            ->assertJsonPath('counts.performance_reviews', 1)
            ->assertJsonPath('counts.recognitions', 1)
            ->assertJsonPath('recent_activities', fn ($activities) => count($activities) > 0);
    }

    public function test_charts_return_data(): void
    {
        $token = $this->manager->createToken('api')->plainTextToken;

        $response = $this->withToken($token)
            ->getJson('/api/reports/charts')
            ->assertOk()
            ->assertJsonPath('employees_by_department.0.value', 1)
            ->assertJsonPath('enrollment_stats', fn ($items) => collect($items)->contains('status', 'enrolled') && collect($items)->sum('value') >= 1)
            ->assertJsonPath('performance_distribution', fn ($items) => collect($items)->sum('value') === 1)
            ->assertJson(
                fn ($json) => $json
                    ->where('performance_distribution.3.name', '75-100 (Excellent)')
                    ->where('performance_distribution.3.value', 1)
                    ->etc()
            );
    }

    public function test_employee_dashboard_activities_only_cover_themselves(): void
    {
        // Someone else's goal and recognition must not leak into the feed.
        $other = $this->employee('Other Person', 'other@pdms.ph', 'EMP-002');
        Goal::create(['employee_id' => $other->id, 'manager_id' => $this->manager->id, 'created_by' => $this->manager->id, 'title' => 'Not yours', 'status' => 'active']);
        $category = RecognitionCategory::first();
        Recognition::create(['from_employee_id' => $other->id, 'to_employee_id' => $other->id, 'recognition_category_id' => $category->id, 'title' => 'Theirs', 'status' => 'approved', 'points' => 5, 'recognized_at' => now()]);

        $activities = $this->withToken($this->employee->user->createToken('api')->plainTextToken)
            ->getJson('/api/reports/dashboard')
            ->assertOk()
            ->json('recent_activities');

        $this->assertNotEmpty($activities);
        // Every row involves this employee — nothing about the other person.
        $this->assertTrue(collect($activities)->every(fn ($a) => $a['employee'] === 'Employee' || $a['employee'] === 'System'));
        $this->assertFalse(collect($activities)->contains(fn ($a) => $a['description'] === 'Not yours' || $a['description'] === 'Theirs'));
        // And the enrolled course shows as a personal activity.
        $this->assertTrue(collect($activities)->contains(fn ($a) => $a['title'] === 'Course enrolled' && $a['description'] === 'Leadership 101'));
    }

    public function test_employee_dashboard_counts_are_their_own(): void
    {
        // Someone else's records must not inflate the employee's snapshot.
        $other = $this->employee('Other Person', 'other@pdms.ph', 'EMP-002');
        Goal::create(['employee_id' => $other->id, 'manager_id' => $this->manager->id, 'created_by' => $this->manager->id, 'title' => 'Not yours', 'status' => 'active']);
        PerformanceReview::create(['performance_cycle_id' => PerformanceCycle::first()->id, 'employee_id' => $other->id, 'manager_id' => $this->manager->id, 'status' => 'completed', 'overall_score' => 40]);

        $response = $this->withToken($this->employee->user->createToken('api')->plainTextToken)
            ->getJson('/api/reports/dashboard')
            ->assertOk()
            // The org-wide keys are gone; only self-scoped keys come back.
            ->assertJsonMissingPath('counts.employees')
            ->assertJsonMissingPath('counts.vacant_positions')
            ->assertJsonPath('counts.goals', 1)
            ->assertJsonPath('counts.active_goals', 1)
            ->assertJsonPath('counts.performance_reviews', 1)
            ->assertJsonPath('counts.completed_reviews', 1)
            ->assertJsonPath('counts.enrollments', 1)
            ->assertJsonPath('counts.recognitions', 1);

        // Their own score, not the blended org average of 88.5 and 40.
        $this->assertSame(88.5, (float) $response->json('avg_performance_score'));
    }

    public function test_dashboard_filters_by_department(): void
    {
        Department::create(['name' => 'Sales', 'code' => 'SAL']);
        $token = $this->manager->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson("/api/reports/dashboard?department_id={$this->department->id}")
            ->assertOk()
            ->assertJsonPath('counts.employees', 1);

        $this->withToken($token)
            ->getJson('/api/reports/dashboard?department_id=9999')
            ->assertOk()
            ->assertJsonPath('counts.employees', 0);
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
}
