<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    protected $table = 'attendance';

    protected $fillable = [
        'training_session_id',
        'employee_id',
        'status',
        'check_in',
        'notes',
    ];

    protected $casts = [
        'check_in' => 'datetime',
        'certificate_granted_at' => 'datetime',
    ];

    /** Statuses that count as having attended the session. */
    public const ATTENDED = ['present', 'late'];

    /**
     * Eligible for a certificate: the employee attended and the session has run its course.
     * The certificate itself only exists once an Admin grants it (certificate_granted_at).
     */
    public function isEligibleForCertificate(): bool
    {
        return in_array($this->status, self::ATTENDED, true) && (bool) $this->session?->has_ended;
    }

    public function session()
    {
        return $this->belongsTo(TrainingSession::class, 'training_session_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
