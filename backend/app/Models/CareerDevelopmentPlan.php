<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CareerDevelopmentPlan extends Model
{
    protected $fillable = [
        'employee_id',
        'title',
        'description',
        'status',
        'start_date',
        'target_date',
        'milestones',
        'created_by',
    ];

    protected $casts = [
        'start_date' => 'date',
        'target_date' => 'date',
        'milestones' => 'array',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
