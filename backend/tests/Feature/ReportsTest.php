<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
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

        foreach (['Employee', 'Manager', 'HR Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->manager = $this->userWithRole('Manager', 'manager@example.com');
        $this->employee = $this->employee('Employee', 'employee@example.com', 'EMP-001');

        Goal::create(['employee_id' => $this->employee->id, 'manager_id' => $this->manager->id, 'created_by' => $this->manager->id, 'title' => 'Goal 1', 'status' => 'active', 'description' => 'Desc', 'due_date' => '2026-12-31']);
        $cycle = PerformanceCycle::create(['name' => 'Q1 2026', 'title' => 'Q1 2026', 'created_by' => $this->manager->id, 'start_date' => '2026-01-01', 'end_date' => '2026-03-31', 'status' => 'active']);
        PerformanceReview::create(['performance_cycle_id' => $cycle->id, 'employee_id' => $this->employee->id, 'reviewer_id' => $this->manager->id, 'manager_id' => $this->manager->id, 'status' => 'completed', 'overall_score' => 4.5, 'period_start' => '2026-01-01', 'period_end' => '2026-03-31']);
        $category = RecognitionCategory::create(['name' => 'Teamwork', 'points' => 5]);
        Recognition::create(['from_employee_id' => $this->employee->id, 'to_employee_id' => $this->employee->id, 'recognition_category_id' => $category->id, 'title' => 'Nice', 'status' => 'approved', 'points' => 5, 'recognized_at' => now()]);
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

        $this->withToken($token)
            ->getJson('/api/reports/charts')
            ->assertOk()
            ->assertJsonPath('employees_by_department.0.value', 1)
            ->assertJsonPath('performance_distribution', fn ($items) => collect($items)->sum('value') === 1);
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
