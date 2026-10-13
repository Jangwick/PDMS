<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class SuccessionPosition extends Model
{
    use Archivable;
    protected $fillable = [
        'job_position_id',
        'is_critical',
        'status',
        'urgency',
        'notes',
        'target_date',
    ];

    protected $casts = [
        'is_critical' => 'boolean',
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
