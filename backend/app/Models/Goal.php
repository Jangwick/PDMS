<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class Goal extends Model
{
    use Archivable;
    protected $fillable = [
        'title',
        'description',
        'employee_id',
        'manager_id',
        'status',
        'due_date',
        'weight',
        'created_by',
    ];

    protected $casts = [
        'due_date' => 'date',
        'weight' => 'decimal:2',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function manager()
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignees()
    {
        return $this->hasMany(GoalAssignee::class);
    }

    public function updates()
    {
        return $this->hasMany(GoalUpdate::class);
    }

    public function tasks()
    {
        return $this->hasMany(GoalTask::class)->orderBy('id');
    }
}
