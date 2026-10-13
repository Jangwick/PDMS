<?php

namespace Tests\Feature;

use App\Models\Competency;
use App\Models\CompetencyCategory;
use App\Models\Course;
use App\Models\Employee;
use App\Models\EmployeeCompetency;
use App\Models\PerformanceCycle;
use App\Models\PerformanceReview;
use App\Models\Recommendation;
use App\Models\Training;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReviewRecommendationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Employee $employee;
    private PerformanceReview $review;
    private Competency $competency;

    protected function setUp(): void
    {
        parent::setUp();
        Role::create(['name' => 'Admin', 'guard_name' => 'web']);
        Role::create(['name' => 'Employee', 'guard_name' => 'web']);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('Admin');

        $employeeUser = User::factory()->create();
        $employeeUser->assignRole('Employee');
        $department = \App\Models\Department::create(['name' => 'IT', 'code' => 'IT']);
        $position = \App\Models\JobPosition::create(['department_id' => $department->id, 'title' => 'Dev', 'code' => 'DEV']);
        $this->employee = Employee::create([
            'user_id' => $employeeUser->id, 'employee_code' => 'E1', 'status' => 'active',
            'hire_date' => '2024-01-01',
            'department_id' => $department->id, 'job_position_id' => $position->id,
        ]);

        $category = CompetencyCategory::create(['name' => 'Technical', 'description' => 'tech']);
        $this->competency = Competency::create([
            'competency_category_id' => $category->id,
            'name' => 'Cybersecurity',
            'is_active' => true,
        ]);

        // Weak: level 2 of 5
        EmployeeCompetency::create([
            'employee_id' => $this->employee->id,
            'competency_id' => $this->competency->id,
            'proficiency_level' => 2,
        ]);

        $cycle = PerformanceCycle::create([
            'name' => '2026', 'status' => 'active', 'created_by' => $this->admin->id,
            'start_date' => '2026-01-01', 'end_date' => '2026-12-31',
        ]);

        $this->review = PerformanceReview::create([
            'performance_cycle_id' => $cycle->id,
            'employee_id' => $this->employee->id,
            'manager_id' => $this->admin->id,
            'status' => 'manager_review',
        ]);
    }

    public function test_completing_a_review_recommends_tagged_and_matched_resources(): void
    {
        Course::create(['title' => 'Tagged course', 'competency_id' => $this->competency->id, 'is_published' => true, 'created_by' => $this->admin->id]);
        Course::create(['title' => 'Cybersecurity basics', 'description' => 'learn cybersec', 'is_published' => true, 'created_by' => $this->admin->id]);
        Training::create(['title' => 'Cybersecurity workshop', 'description' => 'hands on', 'trainer' => 'T']);

        $this->actingAs($this->admin)->putJson("/api/performance-reviews/{$this->review->id}", [
            'status' => 'completed',
            'overall_score' => 70,
        ])->assertOk();

        $recommendations = Recommendation::where('employee_id', $this->employee->id)->get();
        // Tagged course + keyword training (keyword course skipped: tag wins for courses)
        $this->assertGreaterThanOrEqual(2, $recommendations->count());
        $this->assertTrue($recommendations->contains(fn ($r) => $r->course_id === Course::where('title', 'Tagged course')->first()->id));
        $this->assertTrue($recommendations->contains('training_id', Training::where('title', 'Cybersecurity workshop')->first()->id));
        $this->assertTrue($recommendations->every(fn ($r) => $r->competency_id === $this->competency->id));
    }

    public function test_generation_is_idempotent(): void
    {
        Course::create(['title' => 'Cybersecurity basics', 'is_published' => true, 'created_by' => $this->admin->id]);

        $this->actingAs($this->admin)->putJson("/api/performance-reviews/{$this->review->id}", ['status' => 'completed', 'overall_score' => 70]);
        // Edit the completed review again — must not duplicate
        $this->actingAs($this->admin)->putJson("/api/performance-reviews/{$this->review->id}", ['summary' => 'ok']);
        app(\App\Services\ReviewRecommendationService::class)->generateFor($this->review->fresh());

        $this->assertSame(1, Recommendation::where('employee_id', $this->employee->id)->count());
    }

    public function test_no_recommendations_when_competencies_adept(): void
    {
        EmployeeCompetency::where('employee_id', $this->employee->id)->update(['proficiency_level' => 4]);
        Course::create(['title' => 'Cybersecurity basics', 'is_published' => true, 'created_by' => $this->admin->id]);

        $this->actingAs($this->admin)->putJson("/api/performance-reviews/{$this->review->id}", ['status' => 'completed', 'overall_score' => 95]);

        $this->assertSame(0, Recommendation::count());
    }

    public function test_show_returns_learning_and_training_evidence(): void
    {
        $this->actingAs($this->admin)
            ->getJson("/api/performance-reviews/{$this->review->id}")
            ->assertOk()
            ->assertJsonStructure(['learning_summary' => ['courses_completed', 'exam_pass_rate'], 'training_summary' => ['sessions_attended'], 'recommendations']);
    }

    public function test_employee_can_accept_and_dismiss_their_recommendation(): void
    {
        $user = $this->employee->user;
        $rec = Recommendation::create([
            'employee_id' => $this->employee->id, 'competency_id' => $this->competency->id,
            'type' => 'training', 'title' => 'X', 'reason' => 'test',
        ]);

        $this->actingAs($user)->postJson("/api/recommendations/{$rec->id}/accept")->assertOk();
        $this->assertTrue($rec->fresh()->is_accepted);

        $this->actingAs($user)->postJson("/api/recommendations/{$rec->id}/dismiss")->assertOk();
        $this->assertNotNull($rec->fresh()->dismissed_at);

        // Another employee cannot touch it
        $other = Employee::create([
            'user_id' => User::factory()->create()->id, 'employee_code' => 'E2', 'status' => 'active',
            'hire_date' => '2024-01-01',
            'department_id' => $this->employee->department_id, 'job_position_id' => $this->employee->job_position_id,
        ]);
        $rec2 = Recommendation::create(['employee_id' => $other->id, 'type' => 'training', 'title' => 'Y', 'reason' => 'x']);
        $this->actingAs($user)->postJson("/api/recommendations/{$rec2->id}/accept")->assertForbidden();
    }
}
