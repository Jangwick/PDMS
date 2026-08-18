<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Quiz extends Model
{
    protected $fillable = [
        'lesson_id',
        'course_id',
        'title',
        'questions',
        'passing_score',
    ];

    protected $casts = [
        'questions' => 'array',
        'passing_score' => 'decimal:2',
    ];

    public function lesson()
    {
        return $this->belongsTo(Lesson::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }
}
