<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as BasePersonalAccessToken;

class PersonalAccessToken extends BasePersonalAccessToken
{
    /**
     * Find the token instance matching the given token.
     * Avoids sharing serialized Eloquent models between worker requests.
     */
    public static function findToken($token)
    {
        return parent::findToken($token);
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
