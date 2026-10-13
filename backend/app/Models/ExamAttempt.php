<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One employee's run at an exam: autosaved answers, then the auto score
 * plus the manual grade for short answers.
 */
class ExamAttempt extends Model
{
    use HasFactory;

    public const STATUSES = ['in_progress', 'submitted', 'graded'];

    protected $fillable = [
        'exam_id',
        'employee_id',
        'attempt_no',
        'started_at',
        'submitted_at',
        'answers',
        'score_points',
        'max_points',
        'percent',
        'passed',
        'graded_by',
        'graded_at',
        'status',
    ];

    protected $casts = [
        'attempt_no' => 'integer',
        'started_at' => 'datetime',
        'submitted_at' => 'datetime',
        'answers' => 'array',
        'score_points' => 'decimal:2',
        'max_points' => 'decimal:2',
        'percent' => 'decimal:2',
        'passed' => 'boolean',
        'graded_at' => 'datetime',
    ];

    public function exam()
    {
        return $this->belongsTo(Exam::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function grader()
    {
        return $this->belongsTo(User::class, 'graded_by');
    }
}
