<?php

namespace Tests\Feature;

use App\Models\Competency;
use App\Models\CompetencyCategory;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeSkill;
use App\Models\JobPosition;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SkillsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employeeUser;
    private User $otherUser;
    private Department $department;
    private JobPosition $position;
    private Employee $owner;
    private Employee $other;
    private CompetencyCategory $category;
    private Competency $competency;
    private Competency $competency2;
    private Skill $skill;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->admin = User::factory()->create(['email' => 'admin@example.com']);
        $this->admin->assignRole('Admin');

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);

        $this->employeeUser = User::factory()->create(['name' => 'Skill Owner', 'email' => 'owner@example.com']);
        $this->employeeUser->assignRole('Employee');
        $this->owner = $this->employeeFor($this->employeeUser, 'EMP-001');

        $this->otherUser = User::factory()->create(['name' => 'Other Person', 'email' => 'other@example.com']);
        $this->otherUser->assignRole('Employee');
        $this->other = $this->employeeFor($this->otherUser, 'EMP-002');

        $this->category = CompetencyCategory::create(['name' => 'Technical', 'description' => 'Technical skills']);
        $this->competency = Competency::create([
            'competency_category_id' => $this->category->id,
            'name' => 'PHP & Laravel',
            'description' => 'Backend development',
            'is_active' => true,
        ]);
        $this->competency2 = Competency::create([
            'competency_category_id' => $this->category->id,
            'name' => 'Database Design',
            'description' => 'Schema design',
            'is_active' => true,
        ]);
        $this->skill = Skill::create([
            'competency_id' => $this->competency->id,
            'name' => 'Eloquent ORM',
            'is_active' => true,
        ]);
    }

    // ---- Skills ----

    public function test_admin_can_create_read_and_update_a_skill(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;

        $created = $this->withToken($token)->postJson('/api/skills', [
            'competency_id' => $this->competency->id,
            'name' => 'REST API Design',
            'description' => 'Designing HTTP APIs',
        ])->assertCreated()->assertJsonPath('competency.id', $this->competency->id);

        $id = $created->json('id');

        $this->withToken($token)->getJson("/api/skills/{$id}")
            ->assertOk()->assertJsonPath('name', 'REST API Design');

        $this->withToken($token)->putJson("/api/skills/{$id}", [
            'name' => 'REST API Design v2',
            'is_active' => false,
        ])->assertOk()->assertJsonPath('name', 'REST API Design v2')->assertJsonPath('is_active', false);

        $this->assertDatabaseHas('skills', ['id' => $id, 'name' => 'REST API Design v2']);
    }

    public function test_skill_index_filters_by_competency_is_active_and_search(): void
    {
        Skill::create(['competency_id' => $this->competency->id, 'name' => 'Blade Templating', 'is_active' => false]);
        Skill::create(['competency_id' => $this->competency2->id, 'name' => 'Indexing Strategy', 'is_active' => true]);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/skills')
            ->assertOk()->assertJsonCount(3, 'data');

        $this->withToken($token)->getJson("/api/skills?competency_id={$this->competency2->id}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Indexing Strategy');

        $this->withToken($token)->getJson('/api/skills?is_active=0')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Blade Templating');

        $this->withToken($token)->getJson('/api/skills?search=eloquent')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Eloquent ORM');
    }

    public function test_archived_skill_is_hidden_until_restored(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/skills/{$this->skill->id}/archive", ['reason' => 'Outdated'])
            ->assertOk();

        $this->withToken($token)->getJson('/api/skills')->assertJsonCount(0, 'data');
        $this->withToken($token)->getJson("/api/skills/{$this->skill->id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/skills?archived=1')
            ->assertOk()->assertJsonPath('data.0.id', $this->skill->id);

        $this->withToken($token)->postJson("/api/skills/{$this->skill->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/skills')->assertJsonCount(1, 'data');
    }

    public function test_skill_under_archived_competency_is_hidden_and_writes_answer_422(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/competencies/{$this->competency->id}/archive")->assertOk();

        $this->withToken($token)->getJson('/api/skills')->assertOk()->assertJsonCount(0, 'data');
        $this->withToken($token)->getJson('/api/skills?archived=all')->assertOk()->assertJsonCount(0, 'data');

        $this->withToken($token)->postJson('/api/skills', [
            'competency_id' => $this->competency->id,
            'name' => 'New Skill',
        ])->assertUnprocessable()->assertJsonPath('message', 'This competency is archived.');

        $other = Skill::create(['competency_id' => $this->competency2->id, 'name' => 'Migrations', 'is_active' => true]);
        $this->withToken($token)->putJson("/api/skills/{$other->id}", [
            'competency_id' => $this->competency->id,
        ])->assertUnprocessable()->assertJsonPath('message', 'This competency is archived.');
    }

    public function test_employee_cannot_write_skills(): void
    {
        $token = $this->employeeUser->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson('/api/skills', [
            'competency_id' => $this->competency->id,
            'name' => 'Nope',
        ])->assertForbidden();

        $this->withToken($token)->putJson("/api/skills/{$this->skill->id}", ['name' => 'Nope'])->assertForbidden();
        $this->withToken($token)->postJson("/api/skills/{$this->skill->id}/archive")->assertForbidden();

        // Employees can still read the catalog.
        $this->withToken($token)->getJson('/api/skills')->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/skills/{$this->skill->id}")->assertOk();
    }

    // ---- Employee skills ----

    public function test_admin_can_assess_and_update_an_employee_skill(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;

        $created = $this->withToken($token)->postJson('/api/employee-skills', [
            'employee_id' => $this->owner->id,
            'skill_id' => $this->skill->id,
            'level' => 3,
            'evidence' => 'Reviewed recent project work.',
        ])->assertCreated()
            ->assertJsonPath('assessed_by', $this->admin->id)
            ->assertJsonPath('level', 3);

        $id = $created->json('id');
        $this->assertNotNull($created->json('assessed_at'));

        $this->withToken($token)->putJson("/api/employee-skills/{$id}", [
            'level' => 4,
            'evidence' => 'Passed the certification exam.',
        ])->assertOk()->assertJsonPath('level', 4);

        $this->assertDatabaseHas('employee_skills', ['id' => $id, 'level' => 4, 'assessed_by' => $this->admin->id]);
    }

    public function test_employee_skill_requires_evidence_and_valid_level(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson('/api/employee-skills', [
            'employee_id' => $this->owner->id,
            'skill_id' => $this->skill->id,
            'level' => 3,
        ])->assertUnprocessable()->assertJsonValidationErrors(['evidence']);

        $this->withToken($token)->postJson('/api/employee-skills', [
            'employee_id' => $this->owner->id,
            'skill_id' => $this->skill->id,
            'level' => 3,
            'evidence' => 'short',
        ])->assertUnprocessable()->assertJsonValidationErrors(['evidence']);

        $this->withToken($token)->postJson('/api/employee-skills', [
            'employee_id' => $this->owner->id,
            'skill_id' => $this->skill->id,
            'level' => 6,
            'evidence' => 'Long enough evidence text.',
        ])->assertUnprocessable()->assertJsonValidationErrors(['level']);
    }

    public function test_duplicate_employee_skill_pair_is_a_422(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;
        $payload = [
            'employee_id' => $this->owner->id,
            'skill_id' => $this->skill->id,
            'level' => 3,
            'evidence' => 'Reviewed recent project work.',
        ];

        $this->withToken($token)->postJson('/api/employee-skills', $payload)->assertCreated();
        $this->withToken($token)->postJson('/api/employee-skills', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['skill_id']);
    }

    public function test_employee_skill_cannot_target_archived_employee_or_skill(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/skills/{$this->skill->id}/archive")->assertOk();
        $this->withToken($token)->postJson('/api/employee-skills', [
            'employee_id' => $this->owner->id,
            'skill_id' => $this->skill->id,
            'level' => 3,
            'evidence' => 'Reviewed recent project work.',
        ])->assertUnprocessable()->assertJsonPath('message', 'This skill is archived.');

        $this->other->archive($this->admin);
        $activeSkill = Skill::create(['competency_id' => $this->competency2->id, 'name' => 'Normalization', 'is_active' => true]);
        $this->withToken($token)->postJson('/api/employee-skills', [
            'employee_id' => $this->other->id,
            'skill_id' => $activeSkill->id,
            'level' => 3,
            'evidence' => 'Reviewed recent project work.',
        ])->assertUnprocessable()->assertJsonPath('message', 'This employee is archived.');
    }

    public function test_employee_skill_index_filters_and_hides_archived_parents(): void
    {
        $skill2 = Skill::create(['competency_id' => $this->competency2->id, 'name' => 'Query Optimization', 'is_active' => true]);
        $row = $this->employeeSkill($this->owner, $this->skill, 3);
        $this->employeeSkill($this->other, $skill2, 5);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/employee-skills')->assertOk()->assertJsonCount(2, 'data');
        $this->withToken($token)->getJson("/api/employee-skills?employee_id={$this->owner->id}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $row->id);
        $this->withToken($token)->getJson("/api/employee-skills?skill_id={$skill2->id}")
            ->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($token)->getJson("/api/employee-skills?competency_id={$this->competency2->id}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.skill.name', 'Query Optimization');

        // Archiving the parent skill hides the assessment row.
        $this->withToken($token)->postJson("/api/skills/{$skill2->id}/archive")->assertOk();
        $this->withToken($token)->getJson('/api/employee-skills')->assertJsonCount(1, 'data');
    }

    public function test_employee_skill_archive_and_restore(): void
    {
        $row = $this->employeeSkill($this->owner, $this->skill, 3);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/employee-skills/{$row->id}/archive")->assertOk();
        $this->withToken($token)->getJson('/api/employee-skills')->assertJsonCount(0, 'data');
        $this->withToken($token)->getJson('/api/employee-skills?archived=1')
            ->assertOk()->assertJsonPath('data.0.id', $row->id);

        $this->withToken($token)->postJson("/api/employee-skills/{$row->id}/restore")->assertOk();
        $this->withToken($token)->getJson('/api/employee-skills')->assertJsonCount(1, 'data');
    }

    public function test_employee_cannot_write_employee_skills(): void
    {
        $row = $this->employeeSkill($this->owner, $this->skill, 3);
        $token = $this->employeeUser->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson('/api/employee-skills', [
            'employee_id' => $this->owner->id,
            'skill_id' => $this->skill->id,
            'level' => 5,
            'evidence' => 'Self reported mastery here.',
        ])->assertForbidden();
        $this->withToken($token)->putJson("/api/employee-skills/{$row->id}", ['level' => 5])->assertForbidden();
        $this->withToken($token)->postJson("/api/employee-skills/{$row->id}/archive")->assertForbidden();
    }

    public function test_non_admin_index_returns_only_own_rows(): void
    {
        $this->employeeSkill($this->owner, $this->skill, 3);
        $skill2 = Skill::create(['competency_id' => $this->competency2->id, 'name' => 'Data Migration', 'is_active' => true]);
        $this->employeeSkill($this->other, $skill2, 4);

        $token = $this->employeeUser->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/employee-skills')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.employee_id', $this->owner->id);

        // Asking for someone else's rows still returns only the caller's own.
        $this->withToken($token)->getJson("/api/employee-skills?employee_id={$this->other->id}")
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_employee_show_includes_skills_for_admin_and_owner_only(): void
    {
        $this->employeeSkill($this->owner, $this->skill, 3);

        $this->as($this->admin)->getJson("/api/employees/{$this->owner->id}")
            ->assertOk()
            ->assertJsonPath('skills.0.skill.name', 'Eloquent ORM');

        $this->as($this->employeeUser)->getJson("/api/employees/{$this->owner->id}")
            ->assertOk()
            ->assertJsonPath('skills.0.skill.name', 'Eloquent ORM');

        $response = $this->as($this->otherUser)->getJson("/api/employees/{$this->owner->id}")->assertOk();
        $this->assertArrayNotHasKey('skills', $response->json());
    }

    private function as(User $user): static
    {
        // The guard caches the user of the previous request.
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user);
    }

    private function employeeFor(User $user, string $code): Employee
    {
        return Employee::create([
            'user_id' => $user->id,
            'department_id' => $this->department->id,
            'job_position_id' => $this->position->id,
            'employee_code' => $code,
            'hire_date' => '2024-01-15',
            'status' => 'active',
        ]);
    }

    private function employeeSkill(Employee $employee, Skill $skill, int $level): EmployeeSkill
    {
        return EmployeeSkill::create([
            'employee_id' => $employee->id,
            'skill_id' => $skill->id,
            'level' => $level,
            'assessed_at' => now(),
            'assessed_by' => $this->admin->id,
            'evidence' => 'Seeded assessment evidence.',
        ]);
    }
}
