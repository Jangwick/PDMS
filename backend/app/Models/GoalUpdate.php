<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoalUpdate extends Model
{
    protected $fillable = [
        'goal_id',
        'employee_id',
        'progress_percent',
        'note',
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
