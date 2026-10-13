<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class Training extends Model
{
    use Archivable;
    protected $fillable = [
        'title',
        'description',
        'trainer',
        'trainer_id',
        'course_id',
        'competency_id',
        'location',
        'is_mandatory',
    ];

    protected $casts = [
        'is_mandatory' => 'boolean',
    ];

    public function sessions()
    {
        return $this->hasMany(TrainingSession::class);
    }

    // Named trainerAccount: `trainer` is the free-text fallback column and
    // `$training->trainer` must keep returning it, not the relation.
    public function trainerAccount()
    {
        return $this->belongsTo(User::class, 'trainer_id');
    }

    // The competency this training develops; used for review recommendations.
    public function competency()
    {
        return $this->belongsTo(Competency::class);
    }

    // The course this training's sessions/exams line up with in Learning Management.
    public function course()
    {
        return $this->belongsTo(Course::class)->withArchived();
    }

    public function exams()
    {
        return $this->morphMany(Exam::class, 'examinable');
    }
}
