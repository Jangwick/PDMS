<?php

namespace Tests\Feature;

use App\Models\LoginLockout;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Employee', 'Admin'] as $role) {
            Role::create(['name' => $role, 'guard_name' => 'web']);
        }

        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'password']);
        $this->admin->assignRole('Admin');
        $this->employee = User::create(['name' => 'Emp', 'email' => 'emp@example.com', 'password' => 'password']);
        $this->employee->assignRole('Employee');
    }

    public function test_index_lists_users_with_status_and_roles(): void
    {
        $locked = User::create(['name' => 'Zed Locked', 'email' => 'zed@example.com', 'password' => 'password', 'otp_email' => 'zed-alt@example.com']);
        $locked->assignRole('Employee');
        foreach (range(1, 6) as $attempt) {
            LoginLockout::recordFailure($locked->email);
        }

        $token = $this->admin->createToken('api')->plainTextToken;
        $response = $this->withToken($token)->getJson('/api/users')->assertOk();

        $rows = collect($response->json('data'));
        $this->assertSame(3, $rows->count());

        $adminRow = $rows->firstWhere('email', 'admin@example.com');
        $this->assertSame('active', $adminRow['status']);
        $this->assertSame(['Admin'], $adminRow['roles']);
        $this->assertFalse($adminRow['otp_bound']);
        $this->assertFalse($adminRow['must_change_password']);
        $this->assertArrayHasKey('password_changed_at', $adminRow);
        $this->assertArrayHasKey('archived_at', $adminRow);

        $lockedRow = $rows->firstWhere('email', 'zed@example.com');
        $this->assertSame('locked', $lockedRow['status']);
        $this->assertTrue($lockedRow['otp_bound']);

        // ?search= matches name or email.
        $this->withToken($token)->getJson('/api/users?search=zed')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'zed@example.com');
        $this->withToken($token)->getJson('/api/users?search=EMP@EXAMPLE')
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_employee_is_forbidden_on_every_endpoint(): void
    {
        $token = $this->employee->createToken('api')->plainTextToken;
        $id = $this->employee->id;

        $this->withToken($token)->getJson('/api/users')->assertForbidden();
        $this->withToken($token)->postJson('/api/users', [])->assertForbidden();
        $this->withToken($token)->putJson("/api/users/{$id}", ['name' => 'X'])->assertForbidden();
        $this->withToken($token)->postJson("/api/users/{$id}/reset-password")->assertForbidden();
        $this->withToken($token)->postJson("/api/users/{$id}/unlock")->assertForbidden();
        $this->withToken($token)->putJson("/api/users/{$id}/otp-email", ['otp_email' => 'a@b.com'])->assertForbidden();
        $this->withToken($token)->postJson("/api/users/{$id}/archive")->assertForbidden();
        $this->withToken($token)->postJson("/api/users/{$id}/restore")->assertForbidden();
    }

    public function test_store_creates_a_user_with_roles_and_a_temporary_password(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;

        $response = $this->withToken($token)->postJson('/api/users', [
            'name' => 'New Person',
            'email' => 'new@example.com',
            'roles' => ['Employee'],
        ])->assertCreated()
            ->assertJsonPath('user.email', 'new@example.com')
            ->assertJsonPath('user.roles.0.name', 'Employee')
            ->assertJsonStructure(['temporary_password']);

        $created = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertTrue($created->hasRole('Employee'));
        $this->assertTrue($created->must_change_password);
        $this->assertTrue(Hash::check($response->json('temporary_password'), $created->password));
    }

    public function test_store_with_a_given_password_validates_the_policy(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;

        // Weak password: policy failure, no user created.
        $this->withToken($token)->postJson('/api/users', [
            'name' => 'Weak Pass',
            'email' => 'weak@example.com',
            'roles' => ['Employee'],
            'password' => 'weak@example.com',
            'password_confirmation' => 'weak@example.com',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password']);
        $this->assertDatabaseMissing('users', ['email' => 'weak@example.com']);

        // Unknown role: validation failure too.
        $this->withToken($token)->postJson('/api/users', [
            'name' => 'Bad Role',
            'email' => 'badrole@example.com',
            'roles' => ['Superadmin'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['roles.0']);

        // A compliant password is used as-is: no temporary password is answered.
        $response = $this->withToken($token)->postJson('/api/users', [
            'name' => 'Set Pass',
            'email' => 'setpass@example.com',
            'roles' => ['Employee'],
            'password' => 'Tricky!Passphrase9',
            'password_confirmation' => 'Tricky!Passphrase9',
        ])->assertCreated();
        $this->assertArrayNotHasKey('temporary_password', $response->json());
        $created = User::where('email', 'setpass@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('Tricky!Passphrase9', $created->password));
        $this->assertFalse($created->must_change_password);
    }

    public function test_update_syncs_name_and_roles(): void
    {
        Role::create(['name' => 'Manager', 'guard_name' => 'web']);
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->putJson("/api/users/{$this->employee->id}", [
            'name' => 'Renamed',
            'roles' => ['Manager', 'Employee'],
        ])->assertOk()->assertJsonPath('name', 'Renamed');

        $fresh = $this->employee->fresh();
        $this->assertSame('Renamed', $fresh->name);
        $this->assertTrue($fresh->hasRole('Manager'));
        $this->assertTrue($fresh->hasRole('Employee'));

        $this->withToken($token)->putJson("/api/users/{$this->employee->id}", ['roles' => ['Admin']])
            ->assertOk()->assertJsonPath('roles.0.name', 'Admin');
        $this->assertTrue($this->employee->fresh()->hasRole('Admin'));
    }

    public function test_reset_password_returns_temporary_password_once_and_kills_tokens(): void
    {
        $targetToken = $this->employee->createToken('api')->plainTextToken;
        $this->withToken($targetToken)->getJson('/api/profile')->assertOk();

        // The guard caches the user of the previous request — reset it before
        // acting as a different user inside one test.
        $this->app['auth']->forgetGuards();

        $response = $this->withToken($this->admin->createToken('api')->plainTextToken)
            ->postJson("/api/users/{$this->employee->id}/reset-password")
            ->assertOk()
            ->assertJsonStructure(['temporary_password']);

        $fresh = $this->employee->fresh();
        $this->assertTrue(Hash::check($response->json('temporary_password'), $fresh->password));
        $this->assertTrue($fresh->must_change_password);
        $this->assertNotNull($fresh->password_changed_at);
        $this->assertDatabaseHas('password_histories', ['user_id' => $this->employee->id]);

        // Every token the account held is dead — row and auth-cache gone.
        $this->assertSame(0, $this->employee->fresh()->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($targetToken)->getJson('/api/profile')->assertUnauthorized();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'password_reset_by_admin',
            'entity_type' => 'users',
            'entity_id' => $this->employee->id,
        ]);
    }

    public function test_unlock_clears_the_sign_in_lock(): void
    {
        foreach (range(1, 6) as $attempt) {
            LoginLockout::recordFailure($this->employee->email);
        }
        $this->assertGreaterThan(0, LoginLockout::secondsLeft($this->employee->email));
        $this->postJson('/api/login', ['email' => 'emp@example.com', 'password' => 'password'])->assertStatus(429);

        $token = $this->admin->createToken('api')->plainTextToken;
        $this->withToken($token)->postJson("/api/users/{$this->employee->id}/unlock")->assertOk();

        $this->assertSame(0, LoginLockout::secondsLeft($this->employee->email));
        $this->postJson('/api/login', ['email' => 'emp@example.com', 'password' => 'password'])->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'account_unlocked',
            'entity_type' => 'users',
            'entity_id' => $this->employee->id,
        ]);
    }

    public function test_otp_email_attach_and_detach(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->putJson("/api/users/{$this->employee->id}/otp-email", ['otp_email' => 'second@example.com'])
            ->assertOk()->assertJsonPath('otp_email', 'second@example.com');
        $this->assertSame('second@example.com', $this->employee->fresh()->otp_email);

        $this->withToken($token)
            ->putJson("/api/users/{$this->employee->id}/otp-email", ['otp_email' => 'not-an-email'])
            ->assertUnprocessable();

        $this->withToken($token)
            ->putJson("/api/users/{$this->employee->id}/otp-email", ['otp_email' => null])
            ->assertOk()->assertJsonPath('otp_email', null);
        $this->assertNull($this->employee->fresh()->otp_email);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'otp_email_changed',
            'entity_type' => 'users',
            'entity_id' => $this->employee->id,
        ]);
    }

    public function test_archive_deactivates_and_restore_reactivates(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/users/{$this->employee->id}/archive", ['reason' => 'Left the company'])
            ->assertOk()->assertJsonPath('message', 'User deactivated.');

        // Deactivated accounts answer 403 at sign-in, not "wrong credentials".
        $this->postJson('/api/login', ['email' => 'emp@example.com', 'password' => 'password'])
            ->assertForbidden()->assertJsonPath('message', 'This account is deactivated.');

        // A deactivated account can still be unlocked or edited by an Admin.
        $this->withToken($token)
            ->putJson("/api/users/{$this->employee->id}", ['name' => 'Still There'])
            ->assertOk()->assertJsonPath('name', 'Still There');
        $this->withToken($token)
            ->postJson("/api/users/{$this->employee->id}/unlock")->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'user_deactivated', 'entity_type' => 'users', 'entity_id' => $this->employee->id]);

        $this->withToken($token)->postJson("/api/users/{$this->employee->id}/restore")
            ->assertOk()->assertJsonPath('message', 'User reactivated.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'user_restored', 'entity_type' => 'users', 'entity_id' => $this->employee->id]);

        $this->postJson('/api/login', ['email' => 'emp@example.com', 'password' => 'password'])->assertOk();
    }

    public function test_admin_cannot_deactivate_their_own_account(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson("/api/users/{$this->admin->id}/archive")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'You cannot deactivate your own account.');
        $this->assertNull($this->admin->fresh()->archived_at);
    }

    public function test_archived_filter_lists_deactivated_users(): void
    {
        $token = $this->admin->createToken('api')->plainTextToken;
        $this->withToken($token)->postJson("/api/users/{$this->employee->id}/archive")->assertOk();

        // The default list hides deactivated accounts.
        $emails = collect($this->withToken($token)->getJson('/api/users')->json('data'))->pluck('email');
        $this->assertNotContains('emp@example.com', $emails);

        $this->withToken($token)->getJson('/api/users?archived=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'emp@example.com')
            ->assertJsonPath('data.0.status', 'deactivated');

        $this->withToken($token)->getJson('/api/users?archived=all')
            ->assertOk()->assertJsonCount(2, 'data');
    }
}
