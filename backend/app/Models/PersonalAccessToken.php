<?php

namespace App\Models;

use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken as BasePersonalAccessToken;

class PersonalAccessToken extends BasePersonalAccessToken
{
    /**
     * Find the token instance matching the given token.
     * Caches the result to avoid a DB query on every request.
     */
    public static function findToken($token)
    {
        if (strpos($token, '|') === false) {
            return parent::findToken($token);
        }

        $cacheKey = 'sanctum_token:' . hash('sha256', $token);

        return Cache::remember($cacheKey, 300, function () use ($token) {
            return parent::findToken($token);
        });
    }

    /**
     * Get the tokenable model (user) with roles and permissions
     * pre-loaded and cached. This avoids 3 separate DB queries
     * (user, roles, permissions) on every authenticated request
     * when using a remote database like Neon PostgreSQL.
     */
    public function getTokenableAttribute()
    {
        if ($this->tokenable_type === null || $this->tokenable_id === null) {
            return null;
        }

        $cacheKey = 'sanctum_user:' . $this->tokenable_type . ':' . $this->tokenable_id;

        return Cache::remember($cacheKey, 300, function () {
            $user = $this->getRelationValue('tokenable');
            if ($user) {
                $user->load(['roles', 'permissions']);
            }
            return $user;
        });
    }
}
