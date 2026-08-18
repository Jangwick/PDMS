<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SuccessionPosition extends Model
{
    protected $fillable = [
        'job_position_id',
        'status',
        'urgency',
        'notes',
        'target_date',
    ];

    protected $casts = [
        'target_date' => 'date',
    ];

    public function jobPosition()
    {
        return $this->belongsTo(JobPosition::class);
    }

    public function successors()
    {
        return $this->hasMany(SuccessorPool::class)->with(['employee.user', 'addedBy']);
    }
}
