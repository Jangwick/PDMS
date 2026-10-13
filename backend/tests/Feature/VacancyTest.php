<?php

namespace Tests\Feature;

use App\Models\Competency;
use App\Models\CompetencyCategory;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeCompetency;
use App\Models\EmployeeSkill;
use App\Models\JobPosition;
use App\Models\PositionQualification;
use App\Models\Skill;
use App\Models\SuccessionPosition;
use App\Models\SuccessorPool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class VacancyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employeeUser;
    private Department $department;
    private JobPosition $vacantPosition;
    private JobPosition $filledPosition;
    private JobPosition $recentPosition;
    private Competency $competency;
    private Skill $skill;
    private Employee $alice;
    private Employee $bob;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->admin = $this->userWithRole('Admin', 'admin@pdms.ph');
        $this->employeeUser = $this->userWithRole('Employee', 'employee@pdms.ph');

        $this->department = Department::create(['name' => 'Operations', 'code' => 'OPS']);
        $this->vacantPosition = JobPosition::create([
            'department_id' => $this->department->id,
            'title' => 'Production Supervisor',
            'code' => 'PS-001',
            'headcount' => 3,
            'vacancies' => 1,
            'vacant_since' => now()->subDays(120)->toDateString(),
        ]);
        $this->filledPosition = JobPosition::create([
            'department_id' => $this->department->id,
            'title' => 'Production Operator',
            'code' => 'POP-001',
            'headcount' => 10,
            'vacancies' => 0,
        ]);
        $this->recentPosition = JobPosition::create([
            'department_id' => $this->department->id,
            'title' => 'Quality Analyst',
            'code' => 'QA-001',
            'headcount' => 2,
            'vacancies' => 1,
            'vacant_since' => now()->subDays(45)->toDateString(),
        ]);

        $category = CompetencyCategory::create(['name' => 'Leadership']);
        $this->competency = Competency::create(['competency_category_id' => $category->id, 'name' => 'Team Leadership']);
        $this->skill = Skill::create(['competency_id' => $this->competency->id, 'name' => 'Decision Making']);

        // Required competency (weight 2) + optional skill (weight 2) + an
        // optional manual-check item (weight 3, education).
        PositionQualification::create([
            'job_position_id' => $this->vacantPosition->id, 'type' => 'competency',
            'competency_id' => $this->competency->id, 'min_level' => 3, 'is_required' => true, 'weight' => 2,
        ]);
        PositionQualification::create([
            'job_position_id' => $this->vacantPosition->id, 'type' => 'skill',
            'skill_id' => $this->skill->id, 'min_level' => 2, 'is_required' => false, 'weight' => 2,
        ]);
        PositionQualification::create([
            'job_position_id' => $this->vacantPosition->id, 'type' => 'education',
            'description' => 'Bachelor degree', 'is_required' => false, 'weight' => 3,
        ]);

        $this->alice = $this->employee('Alice Reyes', 'alice@pdms.ph', 'EMP-001');
        $this->bob = $this->employee('Bob Cruz', 'bob@pdms.ph', 'EMP-002');
        $this->employee('Carol Lim', 'carol@pdms.ph', 'EMP-003', 'resigned');
    }

    // ---- vacancy flag + vacant list ----

    public function test_is_vacant_flag_follows_open_seats(): void
    {
        $this->assertTrue($this->vacantPosition->is_vacant);
        $this->assertFalse($this->filledPosition->is_vacant);

        $this->vacantPosition->update(['vacancies' => 0]);
        $this->assertFalse($this->vacantPosition->refresh()->is_vacant);
    }

    public function test_vacant_endpoint_lists_only_vacant_positions_with_labels(): void
    {
        $response = $this->as($this->admin)->getJson('/api/job-positions/vacant');

        $response->assertOk()->assertJsonCount(2);
        $ids = collect($response->json())->pluck('id');
        $this->assertContains($this->vacantPosition->id, $ids);
        $this->assertContains($this->recentPosition->id, $ids);
        $this->assertNotContains($this->filledPosition->id, $ids);

        $vacant = collect($response->json())->firstWhere('id', $this->vacantPosition->id);
        $this->assertTrue($vacant['is_vacant']);
        $this->assertCount(3, $vacant['qualifications']);

        $labels = collect($vacant['qualifications'])->pluck('label');
        $this->assertContains('Team Leadership', $labels);
        $this->assertContains('Decision Making', $labels);
        $this->assertContains('Bachelor degree', $labels); // description fallback
    }

    // ---- qualified employees ----

    public function test_qualified_employees_fit_math_and_summary(): void
    {
        EmployeeCompetency::create([
            'employee_id' => $this->alice->id,
            'competency_id' => $this->competency->id,
            'proficiency_level' => 4,
        ]);
        EmployeeSkill::create([
            'employee_id' => $this->alice->id,
            'skill_id' => $this->skill->id,
            'level' => 3,
            'evidence' => 'Assessed by manager',
        ]);
        // Bob has the skill below the required level and no competency.
        EmployeeSkill::create([
            'employee_id' => $this->bob->id,
            'skill_id' => $this->skill->id,
            'level' => 1,
            'evidence' => 'Assessed by manager',
        ]);

        $response = $this->as($this->admin)
            ->getJson("/api/job-positions/{$this->vacantPosition->id}/qualified-employees");

        $response->assertOk();
        $data = $response->json();

        // Only active employees are scored; the resigned one is excluded.
        $this->assertCount(2, $data['candidates']);
        $this->assertSame($this->alice->id, $data['candidates'][0]['employee']['id']);
        $this->assertSame('Alice Reyes', $data['candidates'][0]['employee']['name']);

        // Alice: required met, skill met, manual-check item out of the denominator.
        $aliceFit = $data['candidates'][0]['fit'];
        $this->assertSame(1, $aliceFit['required_met']);
        $this->assertSame(1, $aliceFit['required_total']);
        $this->assertSame(1, $aliceFit['manual_checks']);
        $this->assertSame(100, $aliceFit['fit_percent']);

        // Bob: required competency unmet, skill below level -> earned 0 of 4.
        $bobFit = $data['candidates'][1]['fit'];
        $this->assertSame(0, $bobFit['required_met']);
        $this->assertSame(1, $bobFit['required_total']);
        $this->assertSame(1, $bobFit['manual_checks']);
        $this->assertSame(0, $bobFit['fit_percent']);

        $this->assertSame(2, $data['summary']['total']);
        $this->assertSame(1, $data['summary']['meets_requirements']);
        $this->assertSame(1, $data['summary']['fully_qualified']);
        $this->assertSame(2, $data['summary']['has_manual_checks']);
    }

    public function test_required_manual_check_item_keeps_requirements_unmet(): void
    {
        // Make the education item required: nobody can pass it automatically.
        PositionQualification::where('type', 'education')->update(['is_required' => true]);

        EmployeeCompetency::create([
            'employee_id' => $this->alice->id,
            'competency_id' => $this->competency->id,
            'proficiency_level' => 5,
        ]);
        EmployeeSkill::create([
            'employee_id' => $this->alice->id,
            'skill_id' => $this->skill->id,
            'level' => 5,
            'evidence' => 'Assessed by manager',
        ]);

        $response = $this->as($this->admin)
            ->getJson("/api/job-positions/{$this->vacantPosition->id}/qualified-employees");

        $aliceFit = collect($response->json('candidates'))->firstWhere('employee.id', $this->alice->id)['fit'];
        $this->assertSame(1, $aliceFit['required_met']);
        $this->assertSame(2, $aliceFit['required_total']);
        $this->assertSame(100, $aliceFit['fit_percent']); // manual item still out of the denominator
        $this->assertSame(0, $response->json('summary.meets_requirements'));
        $this->assertSame(0, $response->json('summary.fully_qualified'));
    }

    public function test_position_with_only_manual_check_items_reports_no_fit_percent(): void
    {
        $manualOnly = JobPosition::create([
            'department_id' => $this->department->id,
            'title' => 'Counselor',
            'code' => 'CNS-001',
            'vacancies' => 1,
        ]);
        PositionQualification::create([
            'job_position_id' => $manualOnly->id, 'type' => 'education',
            'description' => 'Master degree', 'is_required' => true, 'weight' => 3,
        ]);
        PositionQualification::create([
            'job_position_id' => $manualOnly->id, 'type' => 'other',
            'description' => 'Panel interview', 'is_required' => false, 'weight' => 1,
        ]);

        $data = $this->as($this->admin)
            ->getJson("/api/job-positions/{$manualOnly->id}/qualified-employees")
            ->assertOk()->json();

        // Nothing was actually scored: no percent, but the reviews stay counted.
        $fit = collect($data['candidates'])->firstWhere('employee.id', $this->alice->id)['fit'];
        $this->assertNull($fit['fit_percent']);
        $this->assertSame(2, $fit['manual_checks']);
        $this->assertSame(0, $data['summary']['fully_qualified']);
    }

    // ---- successor candidates ----

    public function test_add_successor_candidate_creates_position_and_pool_row(): void
    {
        $response = $this->as($this->admin)
            ->postJson("/api/job-positions/{$this->vacantPosition->id}/successor-candidates", [
                'employee_id' => $this->alice->id,
            ]);

        $response->assertCreated()
            ->assertJsonPath('candidate.employee_id', $this->alice->id)
            ->assertJsonPath('succession_position.job_position_id', $this->vacantPosition->id)
            ->assertJsonPath('succession_position.status', 'active')
            // 120 days vacant -> critical urgency.
            ->assertJsonPath('succession_position.urgency', 'critical')
            ->assertJsonPath('succession_position.is_critical', true);

        $this->assertDatabaseHas('successor_pools', [
            'succession_position_id' => $response->json('succession_position.id'),
            'employee_id' => $this->alice->id,
        ]);
    }

    public function test_add_successor_candidate_is_idempotent(): void
    {
        $first = $this->as($this->admin)
            ->postJson("/api/job-positions/{$this->vacantPosition->id}/successor-candidates", [
                'employee_id' => $this->alice->id,
            ])->assertCreated();

        $second = $this->as($this->admin)
            ->postJson("/api/job-positions/{$this->vacantPosition->id}/successor-candidates", [
                'employee_id' => $this->alice->id,
            ]);

        $second->assertOk()
            ->assertJsonPath('succession_position.id', $first->json('succession_position.id'))
            ->assertJsonPath('candidate.id', $first->json('candidate.id'));

        $this->assertSame(1, SuccessionPosition::count());
        $this->assertSame(1, SuccessorPool::count());
    }

    public function test_successor_urgency_scales_with_vacancy_age(): void
    {
        // 45 days vacant -> high.
        $this->as($this->admin)
            ->postJson("/api/job-positions/{$this->recentPosition->id}/successor-candidates", [
                'employee_id' => $this->alice->id,
            ])->assertCreated()
            ->assertJsonPath('succession_position.urgency', 'high')
            ->assertJsonPath('succession_position.is_critical', false);

        // No vacant_since -> medium.
        $this->as($this->admin)
            ->postJson("/api/job-positions/{$this->filledPosition->id}/successor-candidates", [
                'employee_id' => $this->bob->id,
            ])->assertCreated()
            ->assertJsonPath('succession_position.urgency', 'medium');
    }

    public function test_inactive_employee_cannot_be_a_candidate(): void
    {
        $carol = Employee::where('employee_code', 'EMP-003')->firstOrFail();

        $this->as($this->admin)
            ->postJson("/api/job-positions/{$this->vacantPosition->id}/successor-candidates", [
                'employee_id' => $carol->id,
            ])->assertStatus(422);
    }

    // ---- qualifications CRUD ----

    public function test_qualification_store_update_and_index(): void
    {
        $created = $this->as($this->admin)
            ->postJson("/api/job-positions/{$this->filledPosition->id}/qualifications", [
                'type' => 'competency',
                'competency_id' => $this->competency->id,
                'min_level' => 3,
                'weight' => 2,
                'is_required' => true,
            ]);

        $created->assertCreated()
            ->assertJsonPath('label', 'Team Leadership')
            ->assertJsonPath('weight', 2);

        $this->as($this->admin)
            ->putJson("/api/position-qualifications/{$created->json('id')}", [
                'min_level' => 4,
                'weight' => 3,
            ])->assertOk()
            ->assertJsonPath('min_level', 4)
            ->assertJsonPath('weight', 3);

        $index = $this->as($this->admin)
            ->getJson("/api/job-positions/{$this->filledPosition->id}/qualifications");

        $index->assertOk()->assertJsonCount(1)->assertJsonPath('0.label', 'Team Leadership');
    }

    public function test_qualification_validation_requires_matching_ref(): void
    {
        // competency type without competency_id -> 422.
        $this->as($this->admin)
            ->postJson("/api/job-positions/{$this->filledPosition->id}/qualifications", [
                'type' => 'competency',
                'min_level' => 3,
            ])->assertStatus(422);

        // competency type without min_level -> 422.
        $this->as($this->admin)
            ->postJson("/api/job-positions/{$this->filledPosition->id}/qualifications", [
                'type' => 'competency',
                'competency_id' => $this->competency->id,
            ])->assertStatus(422);

        // An archived competency cannot be pointed at.
        $this->competency->archive($this->admin);
        $this->as($this->admin)
            ->postJson("/api/job-positions/{$this->filledPosition->id}/qualifications", [
                'type' => 'competency',
                'competency_id' => $this->competency->id,
                'min_level' => 3,
            ])->assertStatus(422);
    }

    // ---- authorization + archiving ----

    public function test_non_admin_gets_403_on_writes(): void
    {
        $token = $this->employeeUser;
        $qualification = PositionQualification::where('type', 'education')->firstOrFail();

        $this->as($token)->postJson("/api/job-positions/{$this->filledPosition->id}/qualifications", [
            'type' => 'other', 'description' => 'x',
        ])->assertForbidden();

        $this->as($token)->putJson("/api/position-qualifications/{$qualification->id}", [
            'weight' => 5,
        ])->assertForbidden();

        $this->as($token)->postJson("/api/job-positions/{$this->vacantPosition->id}/successor-candidates", [
            'employee_id' => $this->alice->id,
        ])->assertForbidden();

        // Fit scores are confidential: non-admin cannot list qualified employees.
        $this->as($token)
            ->getJson("/api/job-positions/{$this->vacantPosition->id}/qualified-employees")
            ->assertForbidden();

        // …but the vacancy list itself is readable like every other index.
        $this->as($token)->getJson('/api/job-positions/vacant')->assertOk();
    }

    public function test_archived_position_404s_and_leaves_the_vacant_list(): void
    {
        $this->vacantPosition->archive($this->admin);

        $this->as($this->admin)
            ->getJson("/api/job-positions/{$this->vacantPosition->id}/qualified-employees")
            ->assertNotFound();

        $this->as($this->admin)
            ->postJson("/api/job-positions/{$this->vacantPosition->id}/successor-candidates", [
                'employee_id' => $this->alice->id,
            ])->assertNotFound();

        $ids = collect($this->as($this->admin)->getJson('/api/job-positions/vacant')->json())->pluck('id');
        $this->assertNotContains($this->vacantPosition->id, $ids);
        $this->assertContains($this->recentPosition->id, $ids);
    }

    // ---- helpers ----

    private function userWithRole(string $role, string $email): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->assignRole($role);

        return $user;
    }

    private function employee(string $name, string $email, string $code, string $status = 'active'): Employee
    {
        $user = $this->userWithRole('Employee', $email);
        $user->update(['name' => $name]);

        return Employee::create([
            'user_id' => $user->id,
            'department_id' => $this->department->id,
            'job_position_id' => $this->filledPosition->id,
            'employee_code' => $code,
            'hire_date' => '2024-01-15',
            'status' => $status,
        ]);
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
