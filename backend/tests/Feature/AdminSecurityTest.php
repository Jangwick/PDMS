<?php

namespace Tests\Feature;

use App\Mail\EmailChangeCodeMail;
use App\Mail\EmailChangedMail;
use App\Mail\LoginCodeMail;
use App\Mail\PasswordChangedMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Admin account security: no self-registration, a mandatory emailed code for
 * every Admin, the real password policy, and confirmed email changes.
 */
class AdminSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const GOOD_PASSWORD = 'Correct Horse 42!';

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

    public function test_register_is_gone(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'New',
            'email' => 'new@example.com',
            'password' => self::GOOD_PASSWORD,
            'password_confirmation' => self::GOOD_PASSWORD,
        ]);

        $this->assertContains($response->getStatusCode(), [404, 405]);
        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
    }

    public function test_login_otp_off_means_off_for_everyone_including_admins(): void
    {
        config()->set('app.login_otp', 'off');
        Mail::fake();

        // `off` is the no-mailer bypass: even an Admin signs in on the password alone.
        $this->postJson('/api/login', ['email' => 'admin@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonStructure(['token'])
            ->assertJsonMissingPath('otp_required');
        Mail::assertNothingSent();

        $this->postJson('/api/login', ['email' => 'emp@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonStructure(['token'])
            ->assertJsonMissingPath('otp_required');
    }

    public function test_the_default_admins_setting_only_challenges_admins(): void
    {
        config()->set('app.login_otp', 'admins');
        Mail::fake();

        $this->postJson('/api/login', ['email' => 'admin@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('otp_required', true)
            ->assertJsonStructure(['challenge'])
            ->assertJsonMissingPath('token');

        $this->postJson('/api/login', ['email' => 'emp@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonStructure(['token'])
            ->assertJsonMissingPath('otp_required');
    }

    public function test_change_password_enforces_the_policy_and_signs_out_other_devices(): void
    {
        Mail::fake();
        $this->employee->forceFill(['must_change_password' => true])->save();
        $token = $this->employee->createToken('api')->plainTextToken;
        $other = $this->employee->createToken('api')->plainTextToken;

        // A wrong current password is refused on its own key.
        $this->withToken($token)->postJson('/api/change-password', [
            'current_password' => 'nope',
            'password' => self::GOOD_PASSWORD,
            'password_confirmation' => self::GOOD_PASSWORD,
        ])->assertStatus(422)->assertJsonValidationErrors('current_password');

        // A weak password fails on the password key.
        $this->withToken($token)->postJson('/api/change-password', [
            'current_password' => 'password',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertStatus(422)->assertJsonValidationErrors('password');

        $this->withToken($token)->postJson('/api/change-password', [
            'current_password' => 'password',
            'password' => self::GOOD_PASSWORD,
            'password_confirmation' => self::GOOD_PASSWORD,
        ])->assertOk()->assertJsonPath('message', 'Password changed successfully. Other devices were signed out.');

        $this->employee->refresh();
        $this->assertFalse($this->employee->must_change_password);
        $this->assertNotNull($this->employee->password_changed_at);
        $this->assertDatabaseHas('password_histories', ['user_id' => $this->employee->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'password_changed', 'entity_type' => 'auth']);
        Mail::assertSent(PasswordChangedMail::class, fn (PasswordChangedMail $mail) => $mail->hasTo('emp@example.com'));

        // The other session died with the old password; this one lives on.
        $this->app['auth']->forgetGuards();
        $this->withToken($other)->getJson('/api/user')->assertUnauthorized();
        $this->withToken($token)->getJson('/api/user')->assertOk();
    }

    public function test_a_password_cannot_repeat_a_recent_one(): void
    {
        Mail::fake();
        $token = $this->employee->createToken('api')->plainTextToken;
        $change = fn (string $current, string $new) => $this->withToken($token)->postJson('/api/change-password', [
            'current_password' => $current,
            'password' => $new,
            'password_confirmation' => $new,
        ]);

        $change('password', self::GOOD_PASSWORD)->assertOk();

        // The password just set is refused as one of the last five.
        $change(self::GOOD_PASSWORD, self::GOOD_PASSWORD)->assertStatus(422)->assertJsonValidationErrors('password');

        // And it is still refused after the password has moved on: history keeps it.
        $change(self::GOOD_PASSWORD, 'Another Solid 99$')->assertOk();
        $change('Another Solid 99$', self::GOOD_PASSWORD)->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_sign_in_flags_a_forced_password_change(): void
    {
        $this->employee->forceFill(['must_change_password' => true])->save();

        $this->postJson('/api/login', ['email' => 'emp@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('must_change_password', true)
            ->assertJsonStructure(['token']);

        $this->employee->forceFill(['must_change_password' => false])->save();
        $this->postJson('/api/login', ['email' => 'emp@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonMissingPath('must_change_password');
    }

    public function test_an_email_change_is_confirmed_at_the_new_address(): void
    {
        Mail::fake();
        $token = $this->employee->createToken('api')->plainTextToken;

        // A name still updates directly, no code asked.
        $this->withToken($token)->putJson('/api/profile', ['name' => 'Renamed'])
            ->assertOk()->assertJsonPath('data.name', 'Renamed');

        // A new email needs the current password first.
        $this->withToken($token)->putJson('/api/profile', ['email' => 'new@example.com'])
            ->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->withToken($token)->putJson('/api/profile', ['email' => 'new@example.com', 'current_password' => 'nope'])
            ->assertStatus(422)->assertJsonValidationErrors('current_password');

        $response = $this->withToken($token)->putJson('/api/profile', ['email' => 'new@example.com', 'current_password' => 'password'])
            ->assertOk()
            ->assertJsonPath('email_confirmation_required', true)
            ->assertJsonPath('sent_to', 'ne**@example.com')
            ->assertJsonPath('expires_in', 600);
        $challenge = $response->json('challenge');

        // The address has not moved yet: the code to the new mailbox has to come back first.
        $this->assertSame('emp@example.com', $this->employee->fresh()->email);
        $this->assertDatabaseHas('login_challenges', [
            'user_id' => $this->employee->id,
            'purpose' => 'email_change',
            'pending_email' => 'new@example.com',
        ]);
        $code = $this->sentEmailChangeCode('new@example.com');

        $wrong = $code === '000000' ? '000001' : '000000';
        $this->withToken($token)->postJson('/api/profile/email/confirm', ['challenge' => $challenge, 'code' => $wrong])
            ->assertStatus(422)
            ->assertJsonPath('message', 'That code is not correct. 4 tries left.');
        $this->assertSame('emp@example.com', $this->employee->fresh()->email);

        $this->withToken($token)->postJson('/api/profile/email/confirm', ['challenge' => $challenge, 'code' => $code])
            ->assertOk()->assertJsonPath('data.email', 'new@example.com');

        $this->assertSame('new@example.com', $this->employee->fresh()->email);
        $this->assertDatabaseCount('login_challenges', 0);
        Mail::assertSent(EmailChangedMail::class, fn (EmailChangedMail $mail) => $mail->hasTo('emp@example.com'));
    }

    public function test_profile_security_reports_sessions_and_password_age(): void
    {
        Mail::fake();
        $token = $this->employee->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/profile/security')
            ->assertOk()
            ->assertJsonPath('otp_required', false)
            ->assertJsonPath('otp_destination', null)
            ->assertJsonPath('sessions', 1)
            ->assertJsonPath('must_change_password', false)
            ->assertJsonPath('password_changed_at', null);

        $this->withToken($token)->postJson('/api/change-password', [
            'current_password' => 'password',
            'password' => self::GOOD_PASSWORD,
            'password_confirmation' => self::GOOD_PASSWORD,
        ])->assertOk();

        $security = $this->withToken($token)->getJson('/api/profile/security')->assertOk();
        $this->assertGreaterThanOrEqual(1, $security->json('sessions'));
        $this->assertNotNull($security->json('password_changed_at'));

        // An Admin sees where the sign-in code would go — unless OTP is off entirely.
        config()->set('app.login_otp', 'admins');
        $this->app['auth']->forgetGuards();
        $adminToken = $this->admin->createToken('api')->plainTextToken;
        $this->withToken($adminToken)->getJson('/api/profile/security')
            ->assertOk()
            ->assertJsonPath('otp_required', true)
            ->assertJsonPath('otp_destination', 'ad***@example.com');

        config()->set('app.login_otp', 'off');
        $this->withToken($adminToken)->getJson('/api/profile/security')
            ->assertOk()
            ->assertJsonPath('otp_required', false)
            ->assertJsonPath('otp_destination', null);
    }

    public function test_logout_others_kills_every_session_but_the_calling_one(): void
    {
        $token = $this->employee->createToken('api')->plainTextToken;
        $other = $this->employee->createToken('api')->plainTextToken;

        $this->withToken($token)->postJson('/api/logout-others')
            ->assertOk()
            ->assertJsonPath('sessions', 1);

        $this->app['auth']->forgetGuards();
        $this->withToken($other)->getJson('/api/user')->assertUnauthorized();
        $this->withToken($token)->getJson('/api/user')->assertOk();
        $this->assertSame(1, $this->employee->tokens()->count());
    }

    /** The code in the email-change mail that went to this address. */
    private function sentEmailChangeCode(string $to): string
    {
        $code = null;
        Mail::assertSent(EmailChangeCodeMail::class, function (EmailChangeCodeMail $mail) use ($to, &$code) {
            if (! $mail->hasTo($to)) {
                return false;
            }
            $code = $mail->code;

            return true;
        });
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $code);

        return $code;
    }
}
