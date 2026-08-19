<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\JobPosition;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private Department $department;
    private JobPosition $position;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Manager', 'HR Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->department = Department::create(['name' => 'Engineering', 'code' => 'ENG']);
        $this->position = JobPosition::create(['department_id' => $this->department->id, 'title' => 'Engineer', 'code' => 'ENG-1']);
    }

    public function test_user_can_list_notifications(): void
    {
        $user = $this->userWithRole('Employee', 'employee@example.com');
        $notification = $this->createNotification($user, 'goal_assigned', 'New goal assigned', 'Goal details');

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.id', $notification->id)
            ->assertJsonPath('data.0.title', 'New goal assigned')
            ->assertJsonPath('data.0.is_read', false);
    }

    public function test_user_can_filter_notifications_by_read_status(): void
    {
        $user = $this->userWithRole('Employee', 'employee@example.com');
        $this->createNotification($user, 'goal_assigned', 'Unread', 'Unread details');
        $this->createNotification($user, 'recognition_received', 'Read', 'Read details', ['is_read' => true]);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/notifications?is_read=false')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Unread')
            ->assertJsonCount(1, 'data');
    }

    public function test_user_can_get_unread_count(): void
    {
        $user = $this->userWithRole('Employee', 'employee@example.com');
        $this->createNotification($user, 'goal_assigned', 'Unread', 'Details');
        $this->createNotification($user, 'recognition_received', 'Read', 'Details', ['is_read' => true]);

        $this->withToken($user->createToken('api')->plainTextToken)
            ->getJson('/api/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('count', 1);
    }

    public function test_user_can_mark_notification_as_read(): void
    {
        $user = $this->userWithRole('Employee', 'employee@example.com');
        $notification = $this->createNotification($user, 'goal_assigned', 'Unread', 'Details');

        $this->withToken($user->createToken('api')->plainTextToken)
            ->patchJson('/api/notifications/'.$notification->id.'/read')
            ->assertOk()
            ->assertJsonPath('is_read', true)
            ->assertJsonPath('read_at', fn ($value) => $value !== null);

        $this->assertDatabaseHas('notifications', ['id' => $notification->id, 'is_read' => true]);
    }

    public function test_user_can_mark_all_as_read(): void
    {
        $user = $this->userWithRole('Employee', 'employee@example.com');
        $this->createNotification($user, 'goal_assigned', 'First', 'Details');
        $this->createNotification($user, 'recognition_received', 'Second', 'Details');

        $this->withToken($user->createToken('api')->plainTextToken)
            ->patchJson('/api/notifications/mark-all-as-read')
            ->assertOk()
            ->assertJsonPath('updated', 2);

        $this->assertDatabaseMissing('notifications', ['user_id' => $user->id, 'is_read' => false]);
    }

    public function test_user_can_delete_own_notification(): void
    {
        $user = $this->userWithRole('Employee', 'employee@example.com');
        $notification = $this->createNotification($user, 'goal_assigned', 'To delete', 'Details');

        $this->withToken($user->createToken('api')->plainTextToken)
            ->deleteJson('/api/notifications/'.$notification->id)
            ->assertOk();

        $this->assertDatabaseMissing('notifications', ['id' => $notification->id]);
    }

    public function test_user_cannot_delete_another_users_notification(): void
    {
        $user = $this->userWithRole('Employee', 'employee@example.com');
        $other = $this->userWithRole('Employee', 'other@example.com');
        $notification = $this->createNotification($other, 'goal_assigned', 'Other', 'Details');

        $this->withToken($user->createToken('api')->plainTextToken)
            ->deleteJson('/api/notifications/'.$notification->id)
            ->assertForbidden();
    }

    public function test_creating_goal_sends_notification_to_employee(): void
    {
        $manager = $this->userWithRole('Manager', 'manager@example.com');
        $employee = $this->employee('Employee One', 'emp1@example.com');

        $this->withToken($manager->createToken('api')->plainTextToken)
            ->postJson('/api/goals', [
                'title' => 'Complete training',
                'description' => 'Finish mandatory training',
                'employee_id' => $employee->id,
                'status' => 'active',
                'due_date' => now()->addMonth()->toDateString(),
                'weight' => 20,
            ])
            ->assertCreated();

        $this->assertDatabaseHas('notifications', [
            'user_id' => $employee->user_id,
            'type' => 'goal_assigned',
            'title' => 'New goal assigned',
        ]);
    }

    private function userWithRole(string $role, string $email): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->assignRole($role);

        return $user;
    }

    private function employee(string $name, string $email)
    {
        $user = $this->userWithRole('Employee', $email);

        return \App\Models\Employee::create([
            'user_id' => $user->id,
            'department_id' => $this->department->id,
            'job_position_id' => $this->position->id,
            'employee_code' => 'EMP-'.substr(md5($email), 0, 6),
            'hire_date' => '2024-01-15',
            'status' => 'active',
        ]);
    }

    private function createNotification(User $user, string $type, string $title, string $message, array $overrides = []): Notification
    {
        return Notification::create(array_merge([
            'user_id' => $user->id,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data' => [],
            'is_read' => false,
        ], $overrides));
    }
}
