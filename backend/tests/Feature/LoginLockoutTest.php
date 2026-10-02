<?php

namespace Tests\Feature;

use App\Mail\LoginCodeMail;
use App\Models\LoginLockout;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Failed sign-in attempts: five are free, the sixth locks for 5 minutes, the
 * seventh for 10, the eighth and later for 24 hours.
 */
class LoginLockoutTest extends TestCase
{
    use RefreshDatabase;

    private const RIGHT = ['email' => 'user@example.com', 'password' => 'secret-password'];

    private const WRONG = ['email' => 'user@example.com', 'password' => 'not-it'];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['email' => 'user@example.com', 'password' => Hash::make('secret-password')]);
        $this->travelTo('2026-10-03 08:00:00');
    }

    public function test_the_sixth_seventh_and_eighth_failed_attempts_lock_for_5_minutes_10_minutes_and_24_hours(): void
    {
        // Every refusal says how many free attempts remain.
        foreach ([1 => '4 attempts', 2 => '3 attempts', 3 => '2 attempts', 4 => '1 attempt'] as $attempt => $left) {
            $this->postJson('/api/login', self::WRONG)
                ->assertUnauthorized()
                ->assertJsonPath('attempts_left', 5 - $attempt)
                ->assertJsonPath('message', "The provided credentials are incorrect. {$left} left before sign-in is locked.");
        }
        // The fifth is still free, and says what comes next.
        $this->postJson('/api/login', self::WRONG)
            ->assertUnauthorized()
            ->assertJsonPath('attempts_left', 0)
            ->assertJsonPath('message', 'The provided credentials are incorrect. No attempts left: one more failed attempt will lock sign-in for 5 minutes.');

        $this->postJson('/api/login', self::WRONG)
            ->assertStatus(429)
            ->assertJsonPath('retry_after', 300)
            ->assertJsonPath('message', 'Too many failed sign-in attempts. Sign-in is locked for 5 minutes.')
            ->assertHeader('Retry-After', '300');

        // Locked means locked: the right password is refused too, and trying does not count.
        $this->travel(2)->minutes();
        $this->postJson('/api/login', self::RIGHT)->assertStatus(429)->assertJsonPath('retry_after', 180)->assertJsonMissingPath('token');
        $this->postJson('/api/login', self::WRONG)->assertStatus(429);
        $this->assertSame(6, LoginLockout::sole()->failed_attempts);

        // The seventh failed attempt, once the 5 minutes are over.
        $this->travel(3)->minutes();
        $this->travel(1)->seconds();
        $this->postJson('/api/login', self::WRONG)
            ->assertStatus(429)
            ->assertJsonPath('retry_after', 600)
            ->assertJsonPath('message', 'Too many failed sign-in attempts. Sign-in is locked for 10 minutes.');

        // The eighth.
        $this->travel(10)->minutes();
        $this->travel(1)->seconds();
        $this->postJson('/api/login', self::WRONG)
            ->assertStatus(429)
            ->assertJsonPath('retry_after', 86400)
            ->assertJsonPath('message', 'Too many failed sign-in attempts. Sign-in is locked for 24 hours.');
        $this->travel(23)->hours();
        $this->postJson('/api/login', self::RIGHT)->assertStatus(429)->assertJsonPath('message', 'Too many failed sign-in attempts. Sign-in is locked for 1 hour.');

        // After the 24 hours the right password works again and the count is gone.
        $this->travel(1)->hours();
        $this->travel(1)->seconds();
        $this->postJson('/api/login', self::RIGHT)->assertOk()->assertJsonStructure(['token']);
        $this->assertDatabaseCount('login_lockouts', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account_locked', 'entity_type' => 'auth']);
    }

    public function test_a_successful_sign_in_or_a_day_without_failures_starts_the_count_over(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/login', self::WRONG)->assertUnauthorized();
        }
        $this->postJson('/api/login', self::RIGHT)->assertOk();

        // Five more are free again.
        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/login', self::WRONG)->assertUnauthorized();
        }

        // A day later those five are forgotten: this is a first attempt, not a sixth.
        $this->travel(LoginLockout::FORGET_AFTER_HOURS)->hours();
        $this->postJson('/api/login', self::WRONG)->assertUnauthorized();
        $this->assertSame(1, LoginLockout::sole()->failed_attempts);
    }

    public function test_the_count_is_per_sign_in_email_whatever_its_case_and_whether_or_not_an_account_uses_it(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/login', ['email' => 'Nobody@Example.com', 'password' => 'x'])->assertUnauthorized();
        }
        // An email no account uses locks exactly like a real one, so a lock gives nothing away.
        $this->postJson('/api/login', ['email' => 'nobody@example.com', 'password' => 'x'])->assertStatus(429);

        // Someone else's failures do not lock this account.
        $this->postJson('/api/login', self::RIGHT)->assertOk();
    }

    public function test_a_wrong_emailed_code_counts_as_a_failed_attempt(): void
    {
        config(['app.login_otp' => 'bound']);
        $this->user->forceFill(['otp_email' => 'owner@gmail.com'])->save();
        Mail::fake();

        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/login', self::WRONG)->assertUnauthorized();
        }

        // The password is right, but the sign-in is not finished: the count stays.
        $challenge = $this->postJson('/api/login', self::RIGHT)->assertOk()->assertJsonPath('otp_required', true)->json('challenge');
        $code = null;
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });

        $this->postJson('/api/login/otp', ['challenge' => $challenge, 'code' => $code === '111111' ? '222222' : '111111'])
            ->assertStatus(429)
            ->assertJsonPath('retry_after', 300);
        // The lock ends that sign-in: its real code no longer works.
        $this->postJson('/api/login/otp', ['challenge' => $challenge, 'code' => $code])->assertStatus(410);
    }

    public function test_the_unlock_command_lifts_a_lock(): void
    {
        foreach (range(1, 6) as $attempt) {
            $this->postJson('/api/login', self::WRONG);
        }
        $this->postJson('/api/login', self::RIGHT)->assertStatus(429);

        $this->artisan('pdms:unlock USER@example.com')->expectsOutputToContain('is unlocked')->assertExitCode(0);
        $this->postJson('/api/login', self::RIGHT)->assertOk();
    }
}
