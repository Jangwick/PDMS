<?php

namespace Tests\Feature;

use App\Mail\LoginCodeMail;
use App\Models\LoginChallenge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The emailed code that completes a sign-in.
 */
class LoginOtpTest extends TestCase
{
    use RefreshDatabase;

    private const LOGIN = ['email' => 'admin@example.com', 'password' => 'secret-password'];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'Admin', 'guard_name' => 'web']);
        $this->admin = User::factory()->create(['email' => 'admin@example.com', 'password' => Hash::make('secret-password')]);
        $this->admin->assignRole('Admin');
        $this->admin->forceFill(['otp_email' => 'owner@gmail.com'])->save();

        config(['app.login_otp' => 'bound']);
        Mail::fake();
    }

    public function test_the_password_alone_no_longer_signs_in_an_account_with_a_verification_email(): void
    {
        $first = $this->postJson('/api/login', self::LOGIN)
            ->assertOk()
            ->assertJsonPath('otp_required', true)
            ->assertJsonPath('sent_to', 'ow***@gmail.com')
            ->assertJsonMissingPath('token')
            ->assertJsonMissingPath('user');
        $challenge = $first->json('challenge');
        $code = $this->sentCode('owner@gmail.com');

        // The sign-in email and password are what they were; only the code goes to the other mailbox.
        $this->assertSame('admin@example.com', $this->admin->fresh()->email);
        $this->assertSame(0, $this->admin->tokens()->count());

        $wrong = $code === '000000' ? '000001' : '000000';
        $this->postJson('/api/login/otp', ['challenge' => $challenge, 'code' => $wrong])
            ->assertStatus(422)
            ->assertJsonPath('message', 'That code is not correct. 4 tries left.');

        $this->postJson('/api/login/otp', ['challenge' => $challenge, 'code' => $code])
            ->assertOk()
            ->assertJsonPath('user.email', 'admin@example.com')
            ->assertJsonPath('user.roles.0', 'Admin')
            ->assertJsonStructure(['token']);

        // A code works once.
        $this->postJson('/api/login/otp', ['challenge' => $challenge, 'code' => $code])->assertStatus(410);
        $this->assertSame(1, $this->admin->tokens()->count());
        $this->assertDatabaseCount('login_challenges', 0);
    }

    public function test_wrong_password_never_sends_a_code_and_accounts_without_a_verification_email_sign_in_as_before(): void
    {
        $this->postJson('/api/login', ['email' => 'admin@example.com', 'password' => 'not-it'])->assertUnauthorized();
        Mail::assertNothingSent();

        User::factory()->create(['email' => 'plain@example.com', 'password' => Hash::make('secret-password')]);
        $this->postJson('/api/login', ['email' => 'plain@example.com', 'password' => 'secret-password'])->assertOk()->assertJsonStructure(['token']);
        Mail::assertNothingSent();

        // "all" asks everyone, sending to the sign-in email when nothing else is attached.
        config(['app.login_otp' => 'all']);
        $this->postJson('/api/login', ['email' => 'plain@example.com', 'password' => 'secret-password'])->assertOk()->assertJsonPath('otp_required', true);
        $this->sentCode('plain@example.com');

        // "off" asks nobody at all — it is the bypass for when no mailer is running.
        config(['app.login_otp' => 'off']);
        $this->postJson('/api/login', ['email' => 'plain@example.com', 'password' => 'secret-password'])->assertOk()->assertJsonStructure(['token']);
        $this->postJson('/api/login', self::LOGIN)->assertOk()->assertJsonStructure(['token'])->assertJsonMissingPath('otp_required');
    }

    public function test_a_code_expires_and_five_wrong_tries_end_the_sign_in(): void
    {
        $challenge = $this->postJson('/api/login', self::LOGIN)->json('challenge');
        $code = $this->sentCode('owner@gmail.com');

        $this->travel(LoginChallenge::MINUTES + 1)->minutes();
        $this->postJson('/api/login/otp', ['challenge' => $challenge, 'code' => $code])
            ->assertStatus(410)
            ->assertJsonPath('message', 'This sign-in has expired. Enter your email and password again.');

        $challenge = $this->postJson('/api/login', self::LOGIN)->json('challenge');
        $wrong = $this->sentCode('owner@gmail.com') === '111111' ? '222222' : '111111';
        foreach (range(1, LoginChallenge::MAX_ATTEMPTS - 1) as $attempt) {
            $this->postJson('/api/login/otp', ['challenge' => $challenge, 'code' => $wrong])->assertStatus(422);
        }
        $this->postJson('/api/login/otp', ['challenge' => $challenge, 'code' => $wrong])
            ->assertStatus(410)
            ->assertJsonPath('message', 'Too many wrong codes. Enter your email and password again.');
        $this->assertSame(0, $this->admin->tokens()->count());
    }

    public function test_a_new_code_can_be_requested_after_a_minute_and_replaces_the_old_one(): void
    {
        $challenge = $this->postJson('/api/login', self::LOGIN)->json('challenge');
        $old = $this->sentCode('owner@gmail.com');

        $this->postJson('/api/login/otp/resend', ['challenge' => $challenge])->assertStatus(429);

        $this->travel(LoginChallenge::RESEND_AFTER + 1)->seconds();
        Mail::fake();
        $this->postJson('/api/login/otp/resend', ['challenge' => $challenge])->assertOk()->assertJsonPath('sent_to', 'ow***@gmail.com');
        $new = $this->sentCode('owner@gmail.com');

        if ($new !== $old) {
            $this->postJson('/api/login/otp', ['challenge' => $challenge, 'code' => $old])->assertStatus(422);
        }
        $this->postJson('/api/login/otp', ['challenge' => $challenge, 'code' => $new])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_when_the_email_cannot_be_sent_the_sign_in_fails_clearly_and_leaves_nothing_behind(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP is down'));

        $this->postJson('/api/login', self::LOGIN)
            ->assertStatus(502)
            ->assertJsonPath('message', 'The sign-in code could not be sent. Try again in a moment.')
            ->assertJsonMissingPath('token');
        $this->assertDatabaseCount('login_challenges', 0);
    }

    public function test_the_command_attaches_and_detaches_the_verification_email_without_touching_the_credentials(): void
    {
        $password = $this->admin->password;

        $this->artisan('pdms:otp-email admin@example.com second@gmail.com')->assertExitCode(0);
        $this->assertSame('second@gmail.com', $this->admin->fresh()->otp_email);
        $this->assertSame(['admin@example.com', $password], [$this->admin->fresh()->email, $this->admin->fresh()->password]);

        $this->artisan('pdms:otp-email admin@example.com')->assertExitCode(0);
        $this->assertNull($this->admin->fresh()->otp_email);

        $this->artisan('pdms:otp-email nobody@example.com x@gmail.com')->assertExitCode(1);
        $this->artisan('pdms:otp-email admin@example.com not-an-email')->assertExitCode(1);
    }

    /** The code in the email that went to this address. */
    private function sentCode(string $to): string
    {
        $code = null;
        Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use ($to, &$code) {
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
