<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PerformanceImprovementPlan extends Model
{
    protected $fillable = [
        'employee_id',
        'manager_id',
        'title',
        'reason',
        'objectives',
        'start_date',
        'end_date',
        'status',
        'progress',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'progress' => 'decimal:2',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function manager()
    {
        return $this->belongsTo(User::class, 'manager_id');
    }
}
