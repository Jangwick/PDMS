<?php

namespace App\Models;

use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken as BasePersonalAccessToken;

class PersonalAccessToken extends BasePersonalAccessToken
{
    protected static function booted(): void
    {
        // A signed-out token must stop working at once, not when its cached lookup expires.
        static::deleted(fn (self $token) => Cache::forget('sanctum:token:'.$token->token));
    }

    /**
     * Find the token instance matching the given token.
     *
     * Cached (with the user eager-loaded) for 60s: the remote database
     * costs ~110ms per query, and Sanctum otherwise does a token SELECT
     * plus a user SELECT on every request. Deleting a token forgets its
     * entry (see booted); only a bulk delete that skips model events can
     * leave a token usable for up to 60 seconds.
     */
    public static function findToken($token)
    {
        // Keyed by the same hash the `token` column stores ("id|secret" is
        // stored as sha256 of the secret), so a deleted row finds its entry.
        $cacheKey = 'sanctum:token:'.hash('sha256', str($token)->after('|')->toString());

        try {
            $cached = Cache::get($cacheKey);
            if ($cached instanceof self) {
                return $cached;
            }
        } catch (\Throwable) {
            // Cache unavailable (e.g. read-only filesystem) — fall through
            // to the normal database lookup.
        }

        $instance = parent::findToken($token);
        if ($instance) {
            $instance->loadMissing('tokenable');
            try {
                Cache::put($cacheKey, $instance, 60);
            } catch (\Throwable) {
                // Best-effort cache; auth must not depend on it.
            }
        }

        return $instance;
    }

    /**
     * Sanctum touches last_used_at on every request, which is a remote
     * write. Skip it when that's the only change and the stored value is
     * less than 5 minutes old.
     */
    public function save(array $options = [])
    {
        if (array_keys($this->getDirty()) === ['last_used_at']) {
            $original = $this->getOriginal('last_used_at');
            if ($original && $original->gt(now()->subMinutes(5))) {
                return true;
            }
        }

        return parent::save($options);
    }

    /**
     * Get the tokenable model (user) from its normal relation.
     * Keeps authentication state scoped to the current request.
     */
    public function getTokenableAttribute()
    {
        return $this->getRelationValue('tokenable');
    }
}
