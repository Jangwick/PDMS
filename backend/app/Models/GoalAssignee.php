<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoalAssignee extends Model
{
    protected $fillable = [
        'goal_id',
        'employee_id',
        'contribution',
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
