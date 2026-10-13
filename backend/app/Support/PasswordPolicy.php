<?php

namespace App\Support;

use App\Models\PasswordHistory;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * The one password rule for the whole app: change-password, Admin-created
 * accounts and Admin resets all go through PasswordPolicy::rule().
 */
final class PasswordPolicy
{
    public const MIN = 12;

    /** How many previous passwords a new one must not repeat. */
    public const HISTORY = 5;

    /**
     * Validation rules for a new password. Pass the User it belongs to (or a
     * ['name' => ..., 'email' => ...] array for a user being created) so the
     * personal-data and history checks can run. An Admin typing a password for
     * someone else has no confirmation field, so $confirmed can be skipped.
     */
    public static function rule(User|array|null $for = null, bool $required = true, bool $confirmed = true): array
    {
        $name = is_array($for) ? ($for['name'] ?? '') : ($for?->name ?? '');
        $email = is_array($for) ? ($for['email'] ?? '') : ($for?->email ?? '');
        $user = $for instanceof User ? $for : null;

        return array_filter([
            $required ? 'required' : 'nullable',
            'string',
            $confirmed ? 'confirmed' : null,
            Password::min(self::MIN)->mixedCase()->numbers()->symbols(),
            function (string $attribute, string $value, \Closure $fail) use ($name, $email) {
                $lower = Str::lower($value);
                // Pieces too short to matter are skipped: "bo" matches far too much.
                foreach (array_filter([$name, Str::before($email, '@')]) as $piece) {
                    if (Str::length($piece) >= 3 && Str::contains($lower, Str::lower($piece))) {
                        $fail('The password must not contain your name or email address.');
                        break;
                    }
                }
            },
            function (string $attribute, string $value, \Closure $fail) use ($user) {
                if ($user && static::wasUsed($user, $value)) {
                    $fail('The password must not be one of your last '.self::HISTORY.' passwords.');
                }
            },
        ]);
    }

    /** True when the plain password equals the current one or a kept history row. */
    public static function wasUsed(User $user, string $password): bool
    {
        if (Hash::check($password, $user->password)) {
            return true;
        }

        return PasswordHistory::where('user_id', $user->id)
            ->latest('id')
            ->limit(self::HISTORY)
            ->pluck('password_hash')
            ->contains(fn (string $hash) => Hash::check($password, $hash));
    }

    /** Call after a password change. Keeps only the newest HISTORY rows per user. */
    public static function record(User $user): void
    {
        PasswordHistory::create(['user_id' => $user->id, 'password_hash' => $user->password]);

        $keep = PasswordHistory::where('user_id', $user->id)->latest('id')->limit(self::HISTORY)->pluck('id');
        PasswordHistory::where('user_id', $user->id)->whereNotIn('id', $keep)->delete();
    }

    /** The rules in words, in the same order the UI checklist renders them. */
    public static function describe(): array
    {
        return [
            'At least '.self::MIN.' characters',
            'Upper and lower case letters',
            'A number',
            'A symbol',
            'Not your name or email address',
            'Not one of your last '.self::HISTORY.' passwords',
        ];
    }
}
