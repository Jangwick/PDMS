<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class CareerDevelopmentPlan extends Model
{
    use Archivable;
    protected $fillable = [
        'employee_id',
        'title',
        'objectives',
        'target_job_position_id',
        'status',
        'progress',
    ];

    protected $casts = [
        'progress' => 'integer',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function targetPosition()
    {
        return $this->belongsTo(JobPosition::class, 'target_job_position_id');
    }
}
