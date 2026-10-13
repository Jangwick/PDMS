<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class TrainingSession extends Model
{
    use Archivable;
    protected $fillable = [
        'training_id',
        'start_time',
        'end_time',
        'capacity',
        'status',
    ];

    protected $casts = [
        'start_time' => 'datetime',
        'end_time' => 'datetime',
        'capacity' => 'integer',
    ];

    protected $appends = ['has_ended'];

    /**
     * The session's end has passed and it was not cancelled. Sent with every session so
     * the page and the server agree on when certificates can be granted.
     */
    public function getHasEndedAttribute(): bool
    {
        return $this->status !== 'cancelled' && (bool) $this->end_time?->isPast();
    }

    public function training()
    {
        return $this->belongsTo(Training::class);
    }

    public function attendances()
    {
        return $this->hasMany(Attendance::class);
    }

    public function evaluations()
    {
        return $this->hasMany(Evaluation::class);
    }
}
