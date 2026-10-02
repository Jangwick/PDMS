<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Failed sign-in attempts for one sign-in email, and the lock they lead to.
 *
 * The first five failed attempts cost nothing. The sixth locks sign-in for
 * 5 minutes, the seventh for 10, the eighth and every one after it for 24
 * hours. A successful sign-in, or a day without a failed attempt, starts the
 * count over.
 */
class LoginLockout extends Model
{
    /** Failed attempts that never lock. */
    public const FREE_ATTEMPTS = 5;

    /** Minutes locked, by the number of the failed attempt. */
    public const LOCK_MINUTES = [6 => 5, 7 => 10];

    /** Minutes locked for the eighth failed attempt and every later one. */
    public const LONGEST_LOCK_MINUTES = 24 * 60;

    /** Hours without a failed attempt after which the count starts over. */
    public const FORGET_AFTER_HOURS = 24;

    protected $fillable = [
        'email',
        'failed_attempts',
        'locked_until',
        'last_failed_at',
    ];

    protected $casts = [
        'failed_attempts' => 'integer',
        'locked_until' => 'datetime',
        'last_failed_at' => 'datetime',
    ];

    /** Seconds until this email may try again; 0 when it is not locked. */
    public static function secondsLeft(string $email): int
    {
        $until = static::where('email', static::key($email))->value('locked_until');

        return $until && $until->isFuture() ? (int) ceil(now()->diffInSeconds($until)) : 0;
    }

    /**
     * Count one failed attempt. Returns the row: its locked_until says whether this
     * attempt locked sign-in.
     */
    public static function recordFailure(string $email): static
    {
        // ponytail: two failures landing in the same instant can be counted as one;
        // lock the row for update if exact counting under attack ever matters.
        $row = static::firstOrNew(['email' => static::key($email)]);

        if ($row->last_failed_at?->lte(now()->subHours(static::FORGET_AFTER_HOURS))) {
            $row->failed_attempts = 0;
        }

        $row->failed_attempts++;
        $minutes = $row->failed_attempts <= static::FREE_ATTEMPTS
            ? 0
            : (static::LOCK_MINUTES[$row->failed_attempts] ?? static::LONGEST_LOCK_MINUTES);
        $row->locked_until = $minutes ? now()->addMinutes($minutes) : null;
        $row->last_failed_at = now();
        $row->save();

        return $row;
    }

    /** A sign-in went through, or an Admin lifted the lock. */
    public static function clear(string $email): void
    {
        static::where('email', static::key($email))->delete();
    }

    private static function key(string $email): string
    {
        return Str::lower(trim($email));
    }
}
