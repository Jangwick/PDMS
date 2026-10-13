<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A registered external system. The bearer token is shown once when the
 * client is created; only its sha256 hash is stored here, so a leaked
 * database backup cannot be replayed against the ingest endpoints.
 */
class IntegrationClient extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'system_code',
        'token_hash',
        'abilities',
        'is_active',
        'last_used_at',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected $casts = [
        'abilities' => 'array',
        'is_active' => 'boolean',
        'last_used_at' => 'datetime',
    ];

    /**
     * Same convention as Sanctum tokenCan: '*' covers every ability.
     */
    public function hasAbility(string $ability): bool
    {
        $abilities = $this->abilities ?? [];

        return in_array('*', $abilities, true) || in_array($ability, $abilities, true);
    }
}
