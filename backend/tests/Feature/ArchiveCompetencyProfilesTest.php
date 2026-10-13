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
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ArchiveCompetencyProfilesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employeeUser;
    private Department $department;
    private JobPosition $position;
    private Employee $owner;
    private CompetencyCategory $category;
    private Competency $competency;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->admin = User::factory()->create(['email' => 'admin@example.com']);
        $this->admin->assignRole('Admin');
        $this->employeeUser = User::factory()->create(['email' => 'viewer@example.com']);
        $this->employeeUser->assignRole('Employee');

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->owner = $this->employee('Competency Owner', 'owner@example.com', 'EMP-001');
        $this->category = CompetencyCategory::create(['name' => 'Technical', 'description' => 'Technical skills']);
        $this->competency = Competency::create([
            'competency_category_id' => $this->category->id,
            'name' => 'Laravel',
            'description' => 'Laravel framework',
            'is_active' => true,
        ]);
    }

    public function test_archive_hides_profile_from_list_and_show_until_restored(): void
    {
        $profile = $this->profile($this->owner, $this->competency, 3);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/competency-profiles/{$profile->id}/archive", ['reason' => 'Assessment withdrawn'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/competency-profiles')->assertJsonCount(0, 'data');
        $this->withToken($token)->getJson("/api/competency-profiles/{$profile->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/competency-profiles?archived=1')
            ->assertOk()->assertJsonPath('data.0.id', $profile->id);
        $this->withToken($token)->getJson('/api/competency-profiles?archived=all')
            ->assertOk()->assertJsonCount(1, 'data');

        $this->withToken($token)->postJson("/api/competency-profiles/{$profile->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/competency-profiles')->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/competency-profiles/{$profile->id}")->assertOk();
    }

    public function test_archived_profile_cannot_be_updated(): void
    {
        $profile = $this->profile($this->owner, $this->competency, 3);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/competency-profiles/{$profile->id}/archive")->assertOk();
        $this->withToken($token)
            ->putJson("/api/competency-profiles/{$profile->id}", ['proficiency_level' => 4])
            ->assertNotFound();
    }

    public function test_employee_role_cannot_archive_or_restore(): void
    {
        $profile = $this->profile($this->owner, $this->competency, 3);
        $token = $this->employeeUser->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/competency-profiles/{$profile->id}/archive")->assertForbidden();

        $profile->archive($this->admin);
        $this->withToken($token)->postJson("/api/competency-profiles/{$profile->id}/restore")->assertForbidden();
    }

    public function test_archived_profiles_are_excluded_from_the_summary(): void
    {
        $this->profile($this->owner, $this->competency, 3);
        $other = $this->profile($this->employee('Other Employee', 'other@example.com', 'EMP-002'), $this->competency, 5);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/competency-profiles/{$other->id}/archive")->assertOk();

        $this->withToken($token)->getJson('/api/competency-profiles')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.level_3', 1)
            ->assertJsonPath('summary.level_5', 0)
            ->assertJsonPath('summary.average', 3);
    }

    public function test_profile_is_hidden_when_its_employee_or_competency_is_archived(): void
    {
        $this->profile($this->owner, $this->competency, 3);
        $token = $this->admin->createToken('api')->plainTextToken;

        // The profile itself stays active: the parent row it would render is gone.
        $this->withToken($token)->postJson("/api/competencies/{$this->competency->id}/archive")->assertOk();
        $this->withToken($token)->getJson('/api/competency-profiles')->assertJsonCount(0, 'data');

        $this->withToken($token)->postJson("/api/competencies/{$this->competency->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/competency-profiles')->assertJsonCount(1, 'data');

        $this->withToken($token)->postJson("/api/employees/{$this->owner->id}/archive")->assertOk();
        $this->withToken($token)->getJson('/api/competency-profiles')->assertJsonCount(0, 'data');
    }

    private function employee(string $name, string $email, string $code): Employee
    {
        $user = User::factory()->create(['name' => $name, 'email' => $email]);
        $user->assignRole('Employee');

        return Employee::create([
            'user_id' => $user->id,
            'department_id' => $this->department->id,
            'job_position_id' => $this->position->id,
            'employee_code' => $code,
            'hire_date' => '2024-01-15',
            'status' => 'active',
        ]);
    }

    private function profile(Employee $employee, Competency $competency, int $level): EmployeeCompetency
    {
        return EmployeeCompetency::create([
            'employee_id' => $employee->id,
            'competency_id' => $competency->id,
            'proficiency_level' => $level,
            'assessed_at' => now(),
            'assessed_by' => $this->admin->id,
            'notes' => null,
        ]);
    }
}
