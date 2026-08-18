<?php

namespace App\Models;

use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken as BasePersonalAccessToken;

class PersonalAccessToken extends BasePersonalAccessToken
{
    /**
     * Find the token instance matching the given token.
     * Overrides the default to cache the token lookup result,
     * avoiding a database query on every authenticated request.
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
     * Get the tokenable model that the token belongs to.
     * Overrides the default to cache the user lookup, avoiding
     * a database query on every authenticated request.
     */
    public function getTokenableAttribute()
    {
        if ($this->tokenable_type === null || $this->tokenable_id === null) {
            return null;
        }

        $cacheKey = 'sanctum_user:' . $this->tokenable_type . ':' . $this->tokenable_id;

        return Cache::remember($cacheKey, 300, function () {
            return $this->getRelationValue('tokenable');
        });
    }
}
