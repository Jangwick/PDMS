<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class PerformanceReview extends Model
{
    use Archivable;
    protected $fillable = [
        'performance_cycle_id',
        'employee_id',
        'manager_id',
        'status',
        'overall_score',
        'summary',
    ];

    protected $casts = [
        'overall_score' => 'decimal:2',
    ];

    public function cycle()
    {
        return $this->belongsTo(PerformanceCycle::class, 'performance_cycle_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function manager()
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function assessors()
    {
        return $this->hasMany(ReviewAssessor::class);
    }

    public function feedbacks()
    {
        return $this->hasMany(Feedback::class);
    }
}
