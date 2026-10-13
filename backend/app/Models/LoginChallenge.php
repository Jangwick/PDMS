<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A sign-in that has passed the password and is waiting for the emailed code.
 */
class LoginChallenge extends Model
{
    /** How long a code stays valid, and how many wrong tries it survives. */
    public const MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    /** Seconds before another code may be requested. */
    public const RESEND_AFTER = 60;

    protected $fillable = [
        'user_id',
        'token_hash',
        'code_hash',
        'attempts',
        'expires_at',
        'last_sent_at',
        'purpose',
        'pending_email',
    ];

    protected $hidden = [
        'token_hash',
        'code_hash',
    ];

    protected $casts = [
        'attempts' => 'integer',
        'expires_at' => 'datetime',
        'last_sent_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
