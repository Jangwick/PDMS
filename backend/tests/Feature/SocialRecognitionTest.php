<?php

namespace Tests\Feature;

use App\Models\Badge;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobPosition;
use App\Models\Recognition;
use App\Models\RecognitionCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SocialRecognitionTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;
    private JobPosition $position;
    private User $manager;
    private Employee $owner;
    private Employee $recipient;
    private Badge $badge;
    private RecognitionCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
        $this->manager = $this->userWithRole('Admin', 'manager@example.com');
        $this->owner = $this->employee('Owner', 'owner@example.com', 'EMP-001');
        $this->recipient = $this->employee('Recipient', 'recipient@example.com', 'EMP-002');
        $this->badge = Badge::create(['name' => 'Star', 'description' => 'Great work', 'points' => 10]);
        $this->category = RecognitionCategory::create(['name' => 'Teamwork', 'description' => 'Working together', 'points' => 5]);
    }

    public function test_manager_can_list_and_filter_recognitions_with_summary(): void
    {
        $this->recognition('pending');
        $this->recognition('approved');

        $this->withToken($this->manager->createToken('api')->plainTextToken)
            ->getJson('/api/recognitions?status=approved')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.approved', 1);
    }

    public function test_employee_can_view_recognitions_but_cannot_create(): void
    {
        $this->recognition('approved');
        $token = $this->owner->user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/recognitions')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->withToken($token)
            ->postJson('/api/recognitions', ['title' => 'Unauthorized'])
            ->assertForbidden();
    }

    public function test_manager_can_approve_recognition(): void
    {
        $recognition = $this->recognition('pending');
        $token = $this->manager->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/recognitions/{$recognition->id}/approve")
            ->assertOk()
            ->assertJsonPath('status', 'approved');
    }

    public function test_manager_can_manage_badges(): void
    {
        $token = $this->manager->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/badges')
            ->assertOk()
            ->assertJsonPath('summary.total', 1);

        $this->withToken($token)
            ->postJson('/api/badges', ['name' => 'New Badge', 'points' => 15])
            ->assertCreated()
            ->assertJsonPath('name', 'New Badge');
    }

    public function test_manager_can_manage_categories(): void
    {
        $token = $this->manager->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/recognition-categories')
            ->assertOk()
            ->assertJsonPath('summary.total', 1);

        $this->withToken($token)
            ->postJson('/api/recognition-categories', ['name' => 'Excellence'])
            ->assertCreated()
            ->assertJsonPath('name', 'Excellence');
    }

    public function test_admin_grants_a_badge_and_a_category_to_an_employee(): void
    {
        $grant = ['to_employee_id' => $this->recipient->id, 'badge_id' => $this->badge->id, 'status' => 'approved'];
        $admin = Employee::create(['user_id' => $this->manager->id, 'department_id' => $this->department->id, 'job_position_id' => $this->position->id, 'employee_code' => 'EMP-ADM', 'hire_date' => '2024-01-15', 'status' => 'active']);
        // Every user is created before the first request: the guard keeps whoever it resolved last.
        $profileless = $this->userWithRole('Admin', 'second.admin@example.com');
        $this->withToken($this->manager->createToken('api')->plainTextToken);

        // The badge lends its name and points; a grant needs no approval step.
        $this->postJson('/api/recognitions', $grant)
            ->assertCreated()
            ->assertJsonPath('title', 'Star')
            ->assertJsonPath('points', 10)
            ->assertJsonPath('status', 'approved')
            ->assertJsonPath('approved_by', $this->manager->id)
            ->assertJsonPath('from_employee_id', $admin->id)
            ->assertJsonPath('recognition_category_id', null);
        $this->postJson('/api/recognitions', ['to_employee_id' => $this->recipient->id, 'recognition_category_id' => $this->category->id, 'status' => 'approved', 'description' => 'Helped three teams ship.'])
            ->assertCreated()
            ->assertJsonPath('title', 'Teamwork')
            ->assertJsonPath('points', 5);
        $this->assertSame(1, $this->badge->recognitions()->count());

        // Both show on the employee's profile...
        $awards = collect($this->getJson('/api/employees/'.$this->recipient->id)->assertOk()->json('awards'));
        $this->assertEqualsCanonicalizing(['Star', 'Teamwork'], $awards->pluck('title')->all());
        $this->assertSame('Star', $awards->firstWhere('badge_id', $this->badge->id)['badge']['name']);

        // ...and in what the employee themselves sees as received.
        $this->app['auth']->forgetGuards();
        $this->withToken($this->recipient->user->createToken('api')->plainTextToken)
            ->getJson('/api/recognitions?mine=1&status=approved')
            ->assertOk()
            ->assertJsonPath('total', 2);
        $this->app['auth']->forgetGuards();
        $this->withToken($this->owner->user->createToken('api')->plainTextToken)
            ->getJson('/api/recognitions?mine=1&status=approved')
            ->assertJsonPath('total', 0);

        // An Admin account without an employee profile has nobody to grant from.
        $this->app['auth']->forgetGuards();
        $this->withToken($profileless->createToken('api')->plainTextToken)
            ->postJson('/api/recognitions', $grant)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Your account has no employee profile to give recognition from. Choose who it is from.');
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

    private function recognition(string $status): Recognition
    {
        return Recognition::create([
            'from_employee_id' => $this->owner->id,
            'to_employee_id' => $this->recipient->id,
            'recognition_category_id' => $this->category->id,
            'badge_id' => $this->badge->id,
            'title' => 'Great job',
            'description' => 'Well done',
            'points' => 10,
            'status' => $status,
            'recognized_at' => now(),
        ]);
    }
}
