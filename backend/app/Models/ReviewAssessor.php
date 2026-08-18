<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReviewAssessor extends Model
{
    protected $fillable = [
        'performance_review_id',
        'assessor_id',
        'assessment_type',
        'score',
        'comments',
        'completed_at',
    ];

    protected $casts = [
        'score' => 'decimal:2',
        'completed_at' => 'datetime',
    ];

    public function review()
    {
        return $this->belongsTo(PerformanceReview::class, 'performance_review_id');
    }

    public function assessor()
    {
        return $this->belongsTo(User::class, 'assessor_id');
    }
}
