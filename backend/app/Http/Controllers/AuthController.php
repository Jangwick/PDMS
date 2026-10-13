<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Mail\LoginCodeMail;
use App\Models\AuditLog;
use App\Models\LoginChallenge;
use App\Models\LoginLockout;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        // Public registration is always Employee. Admins are promoted by an
        // existing Admin through the employees module — accepting a role here
        // would let anyone self-register as Admin.
        $user->assignRole('Employee');

        $token = $user->createToken('api')->plainTextToken;

        $this->logAuthEvent($user, 'registered', 'success', 'Registered as Employee');

        return response()->json([
            'user' => new UserResource($user),
            'token' => $token,
        ], 201);
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|string|email',
            'password' => 'required|string',
        ]);

        // A locked email is refused before the password is even looked at, right or wrong.
        if ($seconds = LoginLockout::secondsLeft($validated['email'])) {
            return $this->lockedResponse($seconds);
        }

        // Eager-load roles and permissions to avoid N+1 queries
        // Each extra query is ~200ms round trip to Supabase Singapore
        // withArchived: a deactivated (archived) account must answer 403, not look like a wrong email.
        $user = User::withArchived()
            ->where('email', $validated['email'])
            ->with(['roles.permissions', 'permissions'])
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            $this->logAuthEvent(null, 'failed_login', 'failure', 'Invalid credentials for '.$validated['email'], [
                'email' => $validated['email'],
            ]);

            return $this->failedAttempt($validated['email'], 'The provided credentials are incorrect.', 401);
        }

        // Checked after the password so the status is only told to someone who knows it.
        if ($user->isArchived()) {
            $this->logAuthEvent($user, 'failed_login', 'failure', 'Deactivated account tried to sign in');

            return response()->json(['message' => 'This account is deactivated.'], 403);
        }

        // The password is right. Where a code is required, it is the code that signs the user in.
        if ($destination = $this->otpDestination($user)) {
            return $this->startChallenge($user, $destination);
        }

        return $this->signIn($user);
    }

    /**
     * The second step of a sign-in: the code that was emailed. A wrong code can be retried (422);
     * an expired or used-up sign-in has to start again from the password (410).
     */
    public function verifyOtp(Request $request)
    {
        $validated = $request->validate([
            'challenge' => 'required|string|size:64',
            'code' => 'required|digits:6',
        ]);

        $challenge = $this->pendingChallenge($validated['challenge']);
        if (! $challenge) {
            return response()->json(['message' => 'This sign-in has expired. Enter your email and password again.'], 410);
        }

        if (! Hash::check($validated['code'], $challenge->code_hash)) {
            $challenge->increment('attempts');
            $left = LoginChallenge::MAX_ATTEMPTS - $challenge->attempts;
            $this->logAuthEvent($challenge->user, 'failed_login', 'failure', 'Wrong sign-in code');

            // A wrong code is a failed sign-in attempt like a wrong password, and can lock the account.
            $lockout = LoginLockout::recordFailure($challenge->user->email);
            if ($lockout->locked_until) {
                $challenge->delete();
                $this->logAuthEvent($challenge->user, 'account_locked', 'failure', 'Sign-in locked after '.$lockout->failed_attempts.' failed attempts');

                return $this->lockedResponse(LoginLockout::secondsLeft($challenge->user->email));
            }

            if ($left <= 0) {
                $challenge->delete();

                return response()->json(['message' => 'Too many wrong codes. Enter your email and password again.'], 410);
            }

            return response()->json(['message' => 'That code is not correct. '.$left.' '.($left === 1 ? 'try' : 'tries').' left.'], 422);
        }

        $user = User::with(['roles.permissions', 'permissions'])->findOrFail($challenge->user_id);
        // A code works once.
        $challenge->delete();

        return $this->signIn($user);
    }

    /**
     * Send a fresh code for a sign-in that is still waiting. The earlier code stops working.
     */
    public function resendOtp(Request $request)
    {
        $validated = $request->validate(['challenge' => 'required|string|size:64']);

        $challenge = $this->pendingChallenge($validated['challenge']);
        if (! $challenge) {
            return response()->json(['message' => 'This sign-in has expired. Enter your email and password again.'], 410);
        }

        $wait = LoginChallenge::RESEND_AFTER - (int) $challenge->last_sent_at->diffInSeconds(now());
        if ($wait > 0) {
            return response()->json(['message' => "Wait {$wait} seconds before asking for another code."], 429);
        }

        $destination = $this->otpDestination($challenge->user);
        abort_unless($destination, 410, 'This sign-in has expired. Enter your email and password again.');

        $code = $this->newCode();
        $challenge->update(['code_hash' => Hash::make($code), 'expires_at' => now()->addMinutes(LoginChallenge::MINUTES), 'last_sent_at' => now()]);

        if (! $this->sendCode($challenge->user, $destination, $code)) {
            return response()->json(['message' => 'The sign-in code could not be sent. Try again in a moment.'], 502);
        }

        return response()->json(['sent_to' => $this->mask($destination), 'expires_in' => LoginChallenge::MINUTES * 60]);
    }

    /**
     * Count a failed sign-in attempt for this email and answer it: the usual refusal, with a warning
     * on the last free attempt, or the lock this attempt has just caused.
     */
    private function failedAttempt(string $email, string $message, int $status)
    {
        $lockout = LoginLockout::recordFailure($email);

        if ($lockout->locked_until) {
            $this->logAuthEvent(null, 'account_locked', 'failure', 'Sign-in locked after '.$lockout->failed_attempts.' failed attempts for '.$email, ['email' => $email]);

            return $this->lockedResponse(LoginLockout::secondsLeft($email));
        }

        // Say how many free attempts remain, so the lock never comes as a surprise.
        $left = LoginLockout::FREE_ATTEMPTS - $lockout->failed_attempts;
        $message .= $left > 0
            ? " {$left} ".($left === 1 ? 'attempt' : 'attempts').' left before sign-in is locked.'
            : ' No attempts left: one more failed attempt will lock sign-in for '.LoginLockout::LOCK_MINUTES[LoginLockout::FREE_ATTEMPTS + 1].' minutes.';

        return response()->json(['message' => $message, 'attempts_left' => $left], $status);
    }

    private function lockedResponse(int $seconds)
    {
        $wait = $seconds >= 3600
            ? (int) ceil($seconds / 3600).' '.(ceil($seconds / 3600) == 1 ? 'hour' : 'hours')
            : (int) ceil($seconds / 60).' '.(ceil($seconds / 60) == 1 ? 'minute' : 'minutes');

        return response()->json([
            'message' => "Too many failed sign-in attempts. Sign-in is locked for {$wait}.",
            'retry_after' => $seconds,
        ], 429)->header('Retry-After', (string) $seconds);
    }

    private function signIn(User $user)
    {
        // A completed sign-in wipes the count of failed attempts.
        LoginLockout::clear($user->email);

        $token = $user->createToken('api')->plainTextToken;

        $this->logAuthEvent($user, 'login', 'success', 'Logged in');

        return response()->json([
            'user' => new UserResource($user),
            'token' => $token,
        ]);
    }

    /**
     * Where this account's sign-in code goes, or null when it signs in with the password alone.
     */
    private function otpDestination(User $user): ?string
    {
        return match (config('app.login_otp')) {
            'all' => $user->otp_email ?: $user->email,
            'bound' => $user->otp_email ?: null,
            default => null,
        };
    }

    /**
     * Park the sign-in until the emailed code comes back. The browser gets an opaque token for
     * it, never an access token.
     */
    private function startChallenge(User $user, string $destination)
    {
        // One waiting sign-in per account, and no stale ones lying around.
        LoginChallenge::where('user_id', $user->id)->orWhere('expires_at', '<', now())->delete();

        $token = Str::random(64);
        $code = $this->newCode();
        $challenge = LoginChallenge::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(LoginChallenge::MINUTES),
            'last_sent_at' => now(),
        ]);

        if (! $this->sendCode($user, $destination, $code)) {
            $challenge->delete();

            return response()->json(['message' => 'The sign-in code could not be sent. Try again in a moment.'], 502);
        }

        return response()->json([
            'otp_required' => true,
            'challenge' => $token,
            'sent_to' => $this->mask($destination),
            'expires_in' => LoginChallenge::MINUTES * 60,
        ]);
    }

    private function pendingChallenge(string $token): ?LoginChallenge
    {
        $challenge = LoginChallenge::with('user')->where('token_hash', hash('sha256', $token))->first();

        if ($challenge && $challenge->expires_at->isPast()) {
            $challenge->delete();

            return null;
        }

        return $challenge;
    }

    private function newCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function sendCode(User $user, string $destination, string $code): bool
    {
        try {
            Mail::to($destination)->send(new LoginCodeMail($code, LoginChallenge::MINUTES));
        } catch (Throwable $exception) {
            report($exception);
            $this->logAuthEvent($user, 'otp_sent', 'failure', 'Sign-in code could not be sent');

            return false;
        }

        $this->logAuthEvent($user, 'otp_sent', 'success', 'Sign-in code sent');

        return true;
    }

    /** "jo****@gmail.com": enough to recognise the mailbox, not enough to learn it. */
    private function mask(string $email): string
    {
        [$name, $domain] = explode('@', $email, 2) + [1 => ''];

        return substr($name, 0, 2).str_repeat('*', max(strlen($name) - 2, 2)).'@'.$domain;
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        $user->currentAccessToken()->delete();

        $this->logAuthEvent($user, 'logout', 'success', 'Logged out');

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function refresh(Request $request)
    {
        $user = $request->user();
        $user->currentAccessToken()->delete();
        $token = $user->createToken('api')->plainTextToken;

        return response()->json([
            'user' => new UserResource($user),
            'token' => $token,
        ]);
    }

    public function profile(Request $request)
    {
        return new UserResource($request->user());
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|string|email|max:255|unique:users,email,' . $user->id,
        ]);

        $user->update($validated);

        return new UserResource($user->fresh());
    }

    public function changePassword(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        return response()->json(['message' => 'Password changed successfully.']);
    }

    private function logAuthEvent(?User $user, string $action, string $status, string $description, array $metadata = []): void
    {
        AuditLog::create([
            'user_id' => $user?->id,
            'action' => $action,
            'entity_type' => 'auth',
            'entity_id' => $user?->id,
            'old_values' => null,
            'new_values' => null,
            'ip_address' => request()?->ip() ?? AuditContext::getIp(),
            'user_agent' => request()?->userAgent() ?? AuditContext::getUserAgent(),
            'status' => $status,
            'method' => request()?->method() ?? 'POST',
            'description' => $description,
            'metadata' => $metadata,
        ]);
    }
}
