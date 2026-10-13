<?php

namespace Tests\Feature;

use App\Models\Competency;
use App\Models\CompetencyCategory;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CompetencyCriteriaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Employee $employee;
    private CompetencyCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->admin = User::factory()->create(['email' => 'admin@pdms.ph']);
        $this->admin->assignRole('Admin');

        $department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $position = JobPosition::create(['department_id' => $department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $employeeUser = User::factory()->create(['name' => 'Emm Employee', 'email' => 'emp@pdms.ph']);
        $employeeUser->assignRole('Employee');
        $this->employee = Employee::create([
            'user_id' => $employeeUser->id,
            'department_id' => $department->id,
            'job_position_id' => $position->id,
            'employee_code' => 'EMP-001',
            'hire_date' => '2024-01-15',
            'status' => 'active',
        ]);

        $this->category = CompetencyCategory::create(['name' => 'Technical', 'description' => 'Technical skills']);
    }

    public function test_criteria_payload_stores_five_rows_and_syncs_the_level_labels(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson('/api/competencies', [
            'competency_category_id' => $this->category->id,
            'name' => 'Laravel',
            'criteria' => $this->criteriaPayload(),
        ])->assertCreated();

        $competency = Competency::firstWhere('name', 'Laravel');
        $this->assertSame(5, $competency->levelCriteria()->count());
        $this->assertDatabaseHas('competency_level_criteria', [
            'competency_id' => $competency->id,
            'level' => 3,
            'label' => 'Intermediate',
            'criteria' => 'Builds a feature on their own.',
        ]);
        $this->assertSame(['Beginner', 'Basic', 'Intermediate', 'Advanced', 'Expert'], $competency->fresh()->proficiency_levels);

        $this->withToken($token)->getJson("/api/competencies/{$competency->id}")
            ->assertOk()
            ->assertJsonCount(5, 'level_criteria')
            ->assertJsonPath('level_criteria.2.label', 'Intermediate');

        $this->withToken($token)->getJson('/api/competencies')
            ->assertOk()
            ->assertJsonCount(5, 'data.0.level_criteria');
    }

    public function test_update_upserts_criteria_and_resyncs_labels(): void
    {
        $competency = $this->competencyWithCriteria();
        $token = $this->admin->createToken('api')->plainTextToken;

        $updated = $this->criteriaPayload();
        $updated[2]['label'] = 'Practitioner';
        $updated[2]['criteria'] = 'Ships a whole feature alone.';

        $this->withToken($token)->putJson("/api/competencies/{$competency->id}", [
            'criteria' => $updated,
        ])->assertOk()->assertJsonPath('proficiency_levels.2', 'Practitioner');

        // Upserted, not duplicated, and a direct proficiency_levels edit is ignored.
        $this->assertSame(5, $competency->levelCriteria()->count());
        $this->assertDatabaseHas('competency_level_criteria', [
            'competency_id' => $competency->id,
            'level' => 3,
            'label' => 'Practitioner',
            'criteria' => 'Ships a whole feature alone.',
        ]);

        $this->withToken($token)->putJson("/api/competencies/{$competency->id}", [
            'proficiency_levels' => ['Bogus'],
        ])->assertOk();
        $this->assertSame('Practitioner', $competency->fresh()->proficiency_levels[2]);
    }

    public function test_activation_requires_all_five_written_criteria(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;

        // No criteria at all, and criteria with blank text, both block activation.
        $this->withToken($token)->postJson('/api/competencies', [
            'competency_category_id' => $this->category->id,
            'name' => 'Half baked',
        ])->assertUnprocessable()->assertJsonValidationErrors('is_active');

        $blank = array_map(fn (array $row) => array_merge($row, ['criteria' => '']), $this->criteriaPayload());
        $this->withToken($token)->postJson('/api/competencies', [
            'competency_category_id' => $this->category->id,
            'name' => 'Half baked',
            'is_active' => true,
            'criteria' => $blank,
        ])->assertUnprocessable()->assertJsonValidationErrors('is_active');

        // Drafts may stay incomplete.
        $draftId = $this->withToken($token)->postJson('/api/competencies', [
            'competency_category_id' => $this->category->id,
            'name' => 'Draft',
            'is_active' => false,
        ])->assertCreated()->json('id');

        // Activating later needs the criteria in the same save or already stored.
        $this->withToken($token)->putJson("/api/competencies/{$draftId}", [
            'is_active' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('is_active');

        $this->withToken($token)->putJson("/api/competencies/{$draftId}", [
            'is_active' => true,
            'criteria' => $this->criteriaPayload(),
        ])->assertOk()->assertJsonPath('is_active', true);

        $this->withToken($token)->postJson('/api/competencies', [
            'competency_category_id' => $this->category->id,
            'name' => 'Ready',
            'criteria' => $this->criteriaPayload(),
        ])->assertCreated()->assertJsonPath('is_active', true);
    }

    public function test_whitespace_only_criteria_cannot_activate_a_competency(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;

        // A cell of spaces is as unwritten as an empty one.
        $padded = $this->criteriaPayload();
        $padded[2]['criteria'] = "  \n\t ";

        $this->withToken($token)->postJson('/api/competencies', [
            'competency_category_id' => $this->category->id,
            'name' => 'Padded',
            'is_active' => true,
            'criteria' => $padded,
        ])->assertUnprocessable()->assertJsonValidationErrors('is_active');

        $padded[2]['criteria'] = 'Builds a feature on their own.';
        $this->withToken($token)->postJson('/api/competencies', [
            'competency_category_id' => $this->category->id,
            'name' => 'Padded',
            'is_active' => true,
            'criteria' => $padded,
        ])->assertCreated()->assertJsonPath('is_active', true);
    }

    public function test_profile_store_requires_written_evidence(): void
    {
        $competency = $this->competencyWithCriteria();
        $token = $this->admin->createToken('api')->plainTextToken;
        $payload = [
            'employee_id' => $this->employee->id,
            'competency_id' => $competency->id,
            'proficiency_level' => 3,
        ];

        $this->withToken($token)->postJson('/api/competency-profiles', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('notes');
        $this->withToken($token)->postJson('/api/competency-profiles', $payload + ['notes' => 'too short'])
            ->assertUnprocessable()->assertJsonValidationErrors('notes');
    }

    public function test_profile_store_stamps_criteria_version_and_suggested_level(): void
    {
        $competency = $this->competencyWithCriteria();
        $token = $this->admin->createToken('api')->plainTextToken;

        $response = $this->withToken($token)->postJson('/api/competency-profiles', [
            'employee_id' => $this->employee->id,
            'competency_id' => $competency->id,
            'proficiency_level' => 3,
            'notes' => 'Observed during the sprint review.',
            'suggested_level' => 4,
        ]);

        $response->assertCreated()
            ->assertJsonPath('criteria_version', hash('sha256', $competency->id.':3:Builds a feature on their own.'))
            ->assertJsonPath('suggested_level', 4);
    }

    public function test_changing_the_assessed_level_restamps_the_criteria_version(): void
    {
        $competency = $this->competencyWithCriteria();
        $token = $this->admin->createToken('api')->plainTextToken;

        $profileId = $this->withToken($token)->postJson('/api/competency-profiles', [
            'employee_id' => $this->employee->id,
            'competency_id' => $competency->id,
            'proficiency_level' => 3,
            'notes' => 'Observed during the sprint review.',
        ])->assertCreated()->json('id');

        $versionAtThree = fn () => hash('sha256', $competency->id.':3:Builds a feature on their own.');

        // A note-only edit keeps the same fingerprint.
        $this->withToken($token)->putJson("/api/competency-profiles/{$profileId}", [
            'notes' => 'Reviewed again, still accurate.',
        ])->assertOk()->assertJsonPath('criteria_version', $versionAtThree());

        // A new level fingerprints that level's criteria.
        $this->withToken($token)->putJson("/api/competency-profiles/{$profileId}", [
            'proficiency_level' => 4,
        ])->assertOk()->assertJsonPath('criteria_version', hash('sha256', $competency->id.':4:Mentors others on the framework.'));

        // Evidence still has to say something when it is sent.
        $this->withToken($token)->putJson("/api/competency-profiles/{$profileId}", [
            'notes' => 'short',
        ])->assertUnprocessable()->assertJsonValidationErrors('notes');
    }

    public function test_certificate_prints_the_criteria_for_the_certified_level(): void
    {
        $competency = $this->competencyWithCriteria();
        $token = $this->admin->createToken('api')->plainTextToken;

        $profileId = $this->withToken($token)->postJson('/api/competency-profiles', [
            'employee_id' => $this->employee->id,
            'competency_id' => $competency->id,
            'proficiency_level' => 4,
            'notes' => 'Consistently performs at the advanced bar.',
        ])->assertCreated()->json('id');

        $this->withToken($token)->postJson("/api/competency-profiles/{$profileId}/certificate")->assertOk();

        $this->withToken($token)->getJson("/api/competency-profiles/{$profileId}/certificate")
            ->assertOk()
            ->assertJsonPath('proficiency_level', 4)
            ->assertJsonPath('level_criteria.level', 4)
            ->assertJsonPath('level_criteria.label', 'Advanced')
            ->assertJsonPath('level_criteria.criteria', 'Mentors others on the framework.');
    }

    private function criteriaPayload(): array
    {
        return [
            ['level' => 1, 'label' => 'Beginner', 'criteria' => 'Needs guidance for every task.', 'evidence_examples' => 'Paired on a ticket.'],
            ['level' => 2, 'label' => 'Basic', 'criteria' => 'Handles small tasks with review.', 'evidence_examples' => null],
            ['level' => 3, 'label' => 'Intermediate', 'criteria' => 'Builds a feature on their own.', 'evidence_examples' => null],
            ['level' => 4, 'label' => 'Advanced', 'criteria' => 'Mentors others on the framework.', 'evidence_examples' => null],
            ['level' => 5, 'label' => 'Expert', 'criteria' => 'Sets the standards others follow.', 'evidence_examples' => null],
        ];
    }

    /**
     * An active competency with the five criteria rows written, as the
     * migration seeded them for existing rows.
     */
    private function competencyWithCriteria(): Competency
    {
        $competency = Competency::create([
            'competency_category_id' => $this->category->id,
            'name' => 'Laravel',
            'description' => 'Laravel framework',
            'is_active' => true,
        ]);

        foreach ($this->criteriaPayload() as $row) {
            $competency->levelCriteria()->create($row);
        }

        return $competency;
    }
}
