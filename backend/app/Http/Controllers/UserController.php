<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AppliesArchivedFilter;
use App\Mail\PasswordChangedMail;
use App\Models\AuditLog;
use App\Models\LoginLockout;
use App\Models\User;
use App\Support\AuditContext;
use App\Support\PasswordPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Admin user management: accounts, roles, sign-in locks, the verification
 * email and deactivation. Every endpoint is Admin-only. User ids resolve
 * past the archive scope (deactivated accounts can still be unlocked or
 * edited); only archive keeps model binding, since an archived user is
 * already deactivated.
 */
class UserController extends Controller
{
    use AppliesArchivedFilter;

    public function index(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $query = $this->applyArchivedFilter(User::with('roles'), $request);

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $query->where(function (Builder $q) use ($search) {
                $q->whereRaw('LOWER(name) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$search]);
            });
        }

        $paginator = $query->orderBy('name')->paginate(20);

        $emails = $paginator->getCollection()->map(fn (User $user) => Str::lower($user->email));
        $locked = LoginLockout::whereIn('email', $emails)
            ->where('locked_until', '>', now())
            ->pluck('email')
            ->flip();

        return response()->json($paginator->through(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->roles->pluck('name'),
            'status' => $user->isArchived() ? 'deactivated' : ($locked->has(Str::lower($user->email)) ? 'locked' : 'active'),
            'otp_bound' => $user->otp_email !== null,
            'must_change_password' => $user->must_change_password,
            'password_changed_at' => $user->password_changed_at,
            'archived_at' => $user->archived_at,
        ]));
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'roles' => 'required|array|min:1',
            'roles.*' => 'exists:roles,name',
        ];
        if ($request->filled('password')) {
            $rules['password'] = PasswordPolicy::rule([
                'name' => (string) $request->input('name'),
                'email' => (string) $request->input('email'),
            ]);
        }
        $validated = $request->validate($rules);

        // No password given: a temporary one is generated, answered here once
        // and never stored as text; the user sets their own at first sign-in.
        $temporary = $request->filled('password') ? null : Str::password(16);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $temporary ?? $validated['password'],
            'must_change_password' => $temporary !== null,
        ]);
        $user->assignRole($validated['roles']);

        $body = ['user' => $user->load('roles')];
        if ($temporary !== null) {
            $body['temporary_password'] = $temporary;
        }

        return response()->json($body, 201);
    }

    public function update(Request $request, string $user)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'roles' => 'sometimes|array|min:1',
            'roles.*' => 'exists:roles,name',
        ]);

        $user = User::withArchived()->findOrFail($user);
        $user->update(Arr::only($validated, 'name'));
        if (isset($validated['roles'])) {
            $user->syncRoles($validated['roles']);
        }

        return response()->json($user->load('roles'));
    }

    /**
     * A new temporary password: shown once here, forces a change at the next
     * sign-in, and kills every token the account still holds.
     */
    public function resetPassword(Request $request, string $user)
    {
        $this->requireManagerOrHigher($request);

        $user = User::withArchived()->findOrFail($user);
        $temporary = Str::password(16);
        $user->update([
            'password' => $temporary,
            'must_change_password' => true,
            'password_changed_at' => now(),
        ]);
        PasswordPolicy::record($user);
        // One delete() per token: a mass relation delete fires no model events,
        // and PersonalAccessToken::findToken would keep serving the cached
        // (revoked) token for up to 60s.
        $user->tokens->each->delete();

        $this->audit($user, 'password_reset_by_admin', 'Password reset by '.$request->user()->email);

        // A broken mailer must not undo the reset — the notice is best-effort.
        try {
            Mail::to($user->email)->send(new PasswordChangedMail());
        } catch (Throwable $exception) {
            report($exception);
        }

        return response()->json([
            'message' => 'Password reset. The user must set a new password at next sign-in.',
            'temporary_password' => $temporary,
        ]);
    }

    public function unlock(Request $request, string $user)
    {
        $this->requireManagerOrHigher($request);

        $user = User::withArchived()->findOrFail($user);
        LoginLockout::clear($user->email);

        $this->audit($user, 'account_unlocked', 'Sign-in lock lifted by '.$request->user()->email);

        return response()->json(['message' => 'Account unlocked.']);
    }

    public function updateOtpEmail(Request $request, string $user)
    {
        $this->requireManagerOrHigher($request);

        $request->validate([
            'otp_email' => 'nullable|email|max:255',
        ]);

        $user = User::withArchived()->findOrFail($user);
        $user->update(['otp_email' => $request->string('otp_email')->trim()->value() ?: null]);

        $this->audit($user, 'otp_email_changed', 'Verification email changed by '.$request->user()->email);

        return response()->json($user->load('roles'));
    }

    public function archive(Request $request, User $user)
    {
        $this->requireManagerOrHigher($request);
        $request->validate(['reason' => 'nullable|string|max:255']);

        if ($user->is($request->user())) {
            return response()->json(['message' => 'You cannot deactivate your own account.'], 422);
        }

        $user->archive($request->user(), $request->string('reason')->trim()->value() ?: null);

        $this->audit($user, 'user_deactivated', 'Account deactivated by '.$request->user()->email);

        return response()->json(['message' => 'User deactivated.', 'data' => $user]);
    }

    public function restore(Request $request, string $user)
    {
        $this->requireManagerOrHigher($request);

        $user = User::withArchived()->findOrFail($user);
        $user->restore();

        $this->audit($user, 'user_restored', 'Account reactivated by '.$request->user()->email);

        return response()->json(['message' => 'User reactivated.', 'data' => $user]);
    }

    /**
     * Security-significant account actions get a named audit entry on top of the
     * generic 'updated'/'archived' rows the model observer already writes.
     */
    private function audit(User $subject, string $action, string $description): void
    {
        AuditLog::create([
            'user_id' => request()?->user()?->id,
            'action' => $action,
            'entity_type' => 'users',
            'entity_id' => $subject->id,
            'old_values' => null,
            'new_values' => null,
            'ip_address' => request()?->ip() ?? AuditContext::getIp(),
            'user_agent' => request()?->userAgent() ?? AuditContext::getUserAgent(),
            'status' => 'success',
            'method' => request()?->method() ?? 'POST',
            'description' => $description,
            'metadata' => ['email' => $subject->email],
        ]);
    }
}
