<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Hashes of a user's recent passwords so a new password cannot repeat them.
 */
class PasswordHistory extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'password_hash',
    ];

    protected $hidden = [
        'password_hash',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
