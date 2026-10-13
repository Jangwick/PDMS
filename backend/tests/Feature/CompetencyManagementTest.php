<?php

namespace Tests\Feature;

use App\Models\Competency;
use App\Models\CompetencyCategory;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeCompetency;
use App\Models\JobPosition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CompetencyManagementTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;
    private JobPosition $position;
    private User $manager;
    private Employee $owner;
    private Employee $otherEmployee;
    private CompetencyCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->manager = $this->userWithRole('Admin', 'manager@example.com');
        $this->owner = $this->employee('Competency Owner', 'owner@example.com', 'EMP-001');
        $this->otherEmployee = $this->employee('Other Employee', 'other@example.com', 'EMP-002');
        $this->category = CompetencyCategory::create(['name' => 'Technical', 'description' => 'Technical skills']);
    }

    public function test_competency_proficiency_level_uses_a_numeric_database_column(): void
    {
        $this->assertContains(
            Schema::getColumnType('employee_competencies', 'proficiency_level'),
            ['integer', 'smallint'],
        );
    }

    public function test_manager_can_list_and_filter_competencies_with_summary(): void
    {
        $this->competency('Laravel', true);
        $this->competency('React', true);
        $this->competency('Legacy Tool', false);

        $response = $this->withToken($this->manager->createToken('api')->plainTextToken)
            ->getJson('/api/competencies?is_active=1');

        $response->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.active', 2)
            ->assertJsonPath('summary.inactive', 0);
    }

    public function test_employee_can_view_competencies_but_cannot_create(): void
    {
        $this->competency('Laravel', true);
        $token = $this->owner->user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/competencies')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->withToken($token)
            ->postJson('/api/competencies', [
                'competency_category_id' => $this->category->id,
                'name' => 'Unauthorized',
            ])
            ->assertForbidden();
    }

    public function test_manager_can_manage_categories_and_see_summary(): void
    {
        CompetencyCategory::create(['name' => 'Soft Skills', 'description' => '']);

        $this->withToken($this->manager->createToken('api')->plainTextToken)
            ->getJson('/api/competency-categories')
            ->assertOk()
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.with_competencies', 0);
    }

    public function test_archiving_a_category_hides_its_competencies(): void
    {
        $competency = $this->competency('Laravel', true);
        $token = $this->manager->createToken('api')->plainTextToken;

        // Archiving a category is allowed even with competencies: they hide with it.
        $this->withToken($token)
            ->postJson("/api/competency-categories/{$this->category->id}/archive")
            ->assertOk();

        $this->withToken($token)->getJson('/api/competencies')
            ->assertOk()->assertJsonCount(0, 'data');

        $this->withToken($token)
            ->postJson("/api/competency-categories/{$this->category->id}/restore")
            ->assertOk();
        $this->withToken($token)->getJson('/api/competencies')
            ->assertOk()->assertJsonPath('data.0.id', $competency->id);
    }

    public function test_manager_can_manage_profiles_and_see_summary(): void
    {
        $competency = $this->competency('Laravel', true);
        $this->profile($this->owner, $competency, 3);
        $this->profile($this->otherEmployee, $competency, 4);

        $response = $this->withToken($this->manager->createToken('api')->plainTextToken)
            ->getJson('/api/competency-profiles');

        $response->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.average', 3.5);
    }

    public function test_employee_only_sees_own_competency_profiles(): void
    {
        $competency = $this->competency('Laravel', true);
        $own = $this->profile($this->owner, $competency, 3);
        $this->profile($this->otherEmployee, $competency, 5);

        $token = $this->owner->user->createToken('api')->plainTextToken;
        $response = $this->withToken($token)
            ->getJson('/api/competency-profiles');

        $response->assertOk()->assertJsonPath('total', 1);
        $this->assertSame($own->id, $response->json('data.0.id'));
    }

    public function test_employee_cannot_create_competency_profile(): void
    {
        $competency = $this->competency('Laravel', true);
        $token = $this->owner->user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/competency-profiles', [
                'employee_id' => $this->owner->id,
                'competency_id' => $competency->id,
                'proficiency_level' => 4,
            ])
            ->assertForbidden();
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

    private function competency(string $name, bool $isActive): Competency
    {
        return Competency::create([
            'competency_category_id' => $this->category->id,
            'name' => $name,
            'description' => 'Description for '.$name,
            'proficiency_levels' => ['Beginner', 'Intermediate', 'Advanced'],
            'is_active' => $isActive,
        ]);
    }

    private function profile(Employee $employee, Competency $competency, int $level): EmployeeCompetency
    {
        return EmployeeCompetency::create([
            'employee_id' => $employee->id,
            'competency_id' => $competency->id,
            'proficiency_level' => $level,
            'assessed_at' => now(),
            'assessed_by' => $this->manager->id,
            'notes' => null,
        ]);
    }
}
