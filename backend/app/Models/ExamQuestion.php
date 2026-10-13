<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One question inside an exam. `correct` holds option keys for the choice
 * types and accepted answers for short_answer.
 */
class ExamQuestion extends Model
{
    use HasFactory;

    public const TYPES = ['multiple_choice', 'multiple_select', 'true_false', 'short_answer'];

    protected $fillable = [
        'exam_id',
        'type',
        'prompt',
        'options',
        'correct',
        'points',
        'explanation',
        'sort_order',
    ];

    protected $casts = [
        'options' => 'array',
        'correct' => 'array',
        'points' => 'integer',
        'sort_order' => 'integer',
    ];

    public function exam()
    {
        return $this->belongsTo(Exam::class);
    }
}
