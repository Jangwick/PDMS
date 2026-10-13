<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\PerformanceCycle;
use App\Models\PerformanceReview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PerformanceManagementTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;
    private JobPosition $position;
    private User $manager;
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
        $this->owner = $this->employee('Review Owner', 'owner@pdms.ph', 'EMP-001');
        $this->otherEmployee = $this->employee('Other Employee', 'other@pdms.ph', 'EMP-002');
    }

    public function test_manager_can_list_and_filter_cycles_with_summary(): void
    {
        $this->cycle('H1 2026', '2026-01-01', '2026-06-30', 'closed');
        $this->cycle('Q3 2026', '2026-07-01', '2026-09-30', 'active');
        $this->cycle('Annual 2026', '2026-10-01', '2026-12-31', 'planning');

        $response = $this->withToken($this->manager->createToken('api')->plainTextToken)
            ->getJson('/api/performance-cycles?search=Q3');

        $response->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.name', 'Q3 2026')
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.planning', 1)
            ->assertJsonPath('summary.active', 1)
            ->assertJsonPath('summary.closed', 1);
    }

    public function test_employee_can_view_cycles_but_cannot_create(): void
    {
        $this->cycle('Active Cycle', now()->toDateString(), now()->addMonth()->toDateString(), 'active');
        $token = $this->owner->user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/performance-cycles')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->withToken($token)
            ->postJson('/api/performance-cycles', [
                'name' => 'Unauthorized',
                'start_date' => now()->toDateString(),
                'end_date' => now()->addMonth()->toDateString(),
            ])
            ->assertForbidden();
    }

    public function test_manager_can_manage_reviews_and_see_summary(): void
    {
        $cycle = $this->cycle('H1 2026', '2026-01-01', '2026-06-30', 'closed');
        $this->review($cycle, $this->owner, 'pending');
        $this->review($cycle, $this->otherEmployee, 'completed', 88.0);

        $response = $this->withToken($this->manager->createToken('api')->plainTextToken)
            ->getJson('/api/performance-reviews');

        $response->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.pending', 1)
            ->assertJsonPath('summary.completed', 1);
    }

    public function test_employee_only_sees_own_reviews(): void
    {
        $cycle = $this->cycle('H1 2026', '2026-01-01', '2026-06-30', 'closed');
        $own = $this->review($cycle, $this->owner, 'pending');
        $this->review($cycle, $this->otherEmployee, 'pending');

        $token = $this->owner->user->createToken('api')->plainTextToken;
        $response = $this->withToken($token)
            ->getJson('/api/performance-reviews');

        $response->assertOk()->assertJsonPath('total', 1);
        $this->assertSame($own->id, $response->json('data.0.id'));
    }

    public function test_manager_can_add_assessor_and_feedback_to_review(): void
    {
        $cycle = $this->cycle('H1 2026', '2026-01-01', '2026-06-30', 'closed');
        $review = $this->review($cycle, $this->owner, 'manager_review');
        $token = $this->manager->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/performance-reviews/{$review->id}/assessors", [
                'assessor_id' => $this->manager->id,
                'assessment_type' => 'manager',
                'score' => 85,
                'comments' => 'Strong leadership.',
            ])
            ->assertCreated()
            ->assertJsonPath('assessment_type', 'manager')
            ->assertJsonPath('score', '85.00');

        $this->withToken($token)
            ->postJson("/api/performance-reviews/{$review->id}/feedbacks", [
                'to_user_id' => $this->owner->user->id,
                'feedback_type' => 'positive',
                'content' => 'Great collaboration.',
            ])
            ->assertCreated()
            ->assertJsonPath('feedback_type', 'positive')
            ->assertJsonPath('content', 'Great collaboration.');
    }

    public function test_completed_review_requires_overall_score(): void
    {
        $cycle = $this->cycle('H1 2026', '2026-01-01', '2026-06-30', 'closed');
        $review = $this->review($cycle, $this->owner, 'manager_review');

        $this->withToken($this->manager->createToken('api')->plainTextToken)
            ->putJson("/api/performance-reviews/{$review->id}", [
                'status' => 'completed',
                'overall_score' => '',
            ])
            ->assertUnprocessable();
    }

    public function test_assigned_manager_can_view_review_details(): void
    {
        $cycle = $this->cycle('H1 2026', '2026-01-01', '2026-06-30', 'closed');
        $review = $this->review($cycle, $this->owner, 'pending');

        $this->withToken($this->manager->createToken('api')->plainTextToken)
            ->getJson("/api/performance-reviews/{$review->id}")
            ->assertOk()
            ->assertJsonPath('id', $review->id);
    }

    public function test_anonymous_feedback_hides_its_author_from_unprivileged_viewers(): void
    {
        $cycle = $this->cycle('H1 2026', '2026-01-01', '2026-06-30', 'closed');
        $review = $this->review($cycle, $this->owner, 'manager_review');
        $peer = $this->otherEmployee->user;

        $this->as($this->manager)->postJson("/api/performance-reviews/{$review->id}/assessors", [
            'assessor_id' => $peer->id,
            'assessment_type' => 'peer',
        ])->assertCreated();

        // One anonymous and one named feedback from the same peer assessor.
        $this->as($peer)->postJson("/api/performance-reviews/{$review->id}/feedbacks", [
            'to_user_id' => $this->owner->user->id,
            'feedback_type' => 'constructive',
            'content' => 'Anonymous note.',
            'is_anonymous' => true,
        ])->assertCreated();
        $this->as($peer)->postJson("/api/performance-reviews/{$review->id}/feedbacks", [
            'to_user_id' => $this->owner->user->id,
            'feedback_type' => 'positive',
            'content' => 'Named note.',
        ])->assertCreated();

        // The reviewee gets the content but never the anonymous author.
        $feedbacks = $this->as($this->owner->user)->getJson("/api/performance-reviews/{$review->id}")
            ->assertOk()->json('feedbacks');
        $this->assertNull($feedbacks[0]['from_user_id']);
        $this->assertNull($feedbacks[0]['from_user']);
        $this->assertSame($peer->id, $feedbacks[1]['from_user_id']);
        $this->assertSame($peer->id, $feedbacks[1]['from_user']['id']);

        // The author and an Admin still see who wrote it.
        $this->as($peer)->getJson("/api/performance-reviews/{$review->id}")
            ->assertOk()
            ->assertJsonPath('feedbacks.0.from_user_id', $peer->id);
        $this->as($this->manager)->getJson("/api/performance-reviews/{$review->id}")
            ->assertOk()
            ->assertJsonPath('feedbacks.0.from_user_id', $peer->id)
            ->assertJsonPath('feedbacks.0.from_user.id', $peer->id);
    }

    public function test_feedback_can_only_target_people_on_the_review(): void
    {
        $cycle = $this->cycle('H1 2026', '2026-01-01', '2026-06-30', 'closed');
        $review = $this->review($cycle, $this->owner, 'manager_review');
        $outsider = $this->userWithRole('Employee', 'outsider@pdms.ph');

        $this->as($this->manager)->postJson("/api/performance-reviews/{$review->id}/assessors", [
            'assessor_id' => $this->otherEmployee->user->id,
            'assessment_type' => 'peer',
        ])->assertCreated();

        // Someone with no part in the review cannot receive feedback on it.
        $this->as($this->manager)->postJson("/api/performance-reviews/{$review->id}/feedbacks", [
            'to_user_id' => $outsider->id,
            'feedback_type' => 'general',
            'content' => 'Off the roster.',
        ])->assertStatus(422)
            ->assertJsonPath('message', 'That person is not part of this review.');

        // The reviewed employee, the manager and an assessor all can.
        foreach ([$this->owner->user->id, $this->manager->id, $this->otherEmployee->user->id] as $toUserId) {
            $this->as($this->manager)->postJson("/api/performance-reviews/{$review->id}/feedbacks", [
                'to_user_id' => $toUserId,
                'feedback_type' => 'general',
                'content' => 'On the roster.',
            ])->assertCreated();
        }
    }

    public function test_an_assessor_cannot_be_duplicated_or_the_reviewed_employee(): void
    {
        $cycle = $this->cycle('H1 2026', '2026-01-01', '2026-06-30', 'closed');
        $review = $this->review($cycle, $this->owner, 'manager_review');

        $this->as($this->manager)->postJson("/api/performance-reviews/{$review->id}/assessors", [
            'assessor_id' => $this->owner->user->id,
            'assessment_type' => 'self',
        ])->assertStatus(422)
            ->assertJsonPath('message', 'The reviewed employee cannot be an assessor.');

        $this->as($this->manager)->postJson("/api/performance-reviews/{$review->id}/assessors", [
            'assessor_id' => $this->otherEmployee->user->id,
            'assessment_type' => 'peer',
        ])->assertCreated();

        $this->as($this->manager)->postJson("/api/performance-reviews/{$review->id}/assessors", [
            'assessor_id' => $this->otherEmployee->user->id,
            'assessment_type' => 'peer',
        ])->assertStatus(422)
            ->assertJsonPath('message', 'Already an assessor on this review.');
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

    private function cycle(string $name, string $startDate, string $endDate, string $status): PerformanceCycle
    {
        return PerformanceCycle::create([
            'name' => $name,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'status' => $status,
            'created_by' => $this->manager->id,
        ]);
    }

    private function review(PerformanceCycle $cycle, Employee $employee, string $status, ?float $score = null): PerformanceReview
    {
        return PerformanceReview::create([
            'performance_cycle_id' => $cycle->id,
            'employee_id' => $employee->id,
            'manager_id' => $this->manager->id,
            'status' => $status,
            'overall_score' => $score,
            'summary' => $status === 'completed' ? 'Final summary' : null,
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
