<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One task of a goal. employee_id is who does it; null means the goal's owner.
 */
class GoalTask extends Model
{
    protected $fillable = [
        'goal_id',
        'employee_id',
        'title',
        'is_done',
        'done_at',
        'done_by',
    ];

    protected $casts = [
        'is_done' => 'boolean',
        'done_at' => 'datetime',
    ];

    public function goal()
    {
        return $this->belongsTo(Goal::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
