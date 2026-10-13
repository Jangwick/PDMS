<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Course extends Model
{
    use Archivable;
    protected $fillable = [
        'title',
        'description',
        'category',
        'thumbnail',
        'duration_minutes',
        'is_published',
        'created_by',
        'start_date',
        'end_date',
        'session_start_time',
        'session_end_time',
        'trainer_id',
        'competency_id',
    ];

    protected $casts = [
        'duration_minutes' => 'integer',
        'is_published' => 'boolean',
        // Plain dates, so a time zone can never move them to the day before.
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
    ];

    protected $appends = ['has_ended'];

    protected static function booted(): void
    {
        // Nobody types the duration in: it is the length of the daily session.
        static::saving(function (Course $course) {
            if ($minutes = $course->dailyMinutes()) {
                $course->duration_minutes = $minutes;
            }
        });
    }

    /**
     * Length of the daily session in minutes, or null when the course has no time slot.
     */
    public function dailyMinutes(): ?int
    {
        if (! $this->session_start_time || ! $this->session_end_time) {
            return null;
        }

        return (int) Carbon::parse($this->session_start_time)->diffInMinutes(Carbon::parse($this->session_end_time));
    }

    /**
     * How many daily sessions the course has: one for every day from its start
     * date to its end date. A course without dates has none.
     */
    public function sessionCount(): int
    {
        return $this->start_date && $this->end_date ? (int) $this->start_date->diffInDays($this->end_date) + 1 : 0;
    }

    /**
     * Every daily session added up, which is what a certificate should state.
     * A course without dates counts as a single session of its stored duration.
     */
    public function totalMinutes(): int
    {
        return (int) $this->duration_minutes * max($this->sessionCount(), 1);
    }

    /**
     * The course has reached its end: the last daily session on the end date is over, or
     * the end date itself is over when no time slot is set. A course without dates never "ends".
     *
     * Course dates and times are clock times at the office, so they are read in the
     * business time zone rather than the server's UTC.
     */
    public function getHasEndedAttribute(): bool
    {
        if (! $this->end_date) {
            return false;
        }

        $lastMoment = $this->end_date->format('Y-m-d').' '.($this->session_end_time ?: '23:59:59');

        return Carbon::parse($lastMoment, config('app.business_timezone'))->isPast();
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function modules()
    {
        return $this->hasMany(CourseModule::class);
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    // Named trainerAccount (not trainer) to match Training, where `trainer`
    // is also the free-text fallback column and would shadow the relation.
    public function trainerAccount()
    {
        return $this->belongsTo(User::class, 'trainer_id');
    }

    // The competency this course teaches; used to recommend it after reviews.
    public function competency()
    {
        return $this->belongsTo(Competency::class);
    }

    public function exams()
    {
        return $this->morphMany(Exam::class, 'examinable');
    }
}
