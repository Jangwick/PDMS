<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Recommendation extends Model
{
    protected $fillable = [
        'employee_id',
        'competency_id',
        'course_id',
        'training_id',
        'type',
        'title',
        'description',
        'confidence',
        'reason',
        'is_accepted',
        'accepted_at',
        'dismissed_at',
    ];

    protected $casts = [
        'confidence' => 'decimal:2',
        'is_accepted' => 'boolean',
        'accepted_at' => 'datetime',
        'dismissed_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function competency()
    {
        return $this->belongsTo(Competency::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function training()
    {
        return $this->belongsTo(Training::class);
    }

    public function scopeOpen($query)
    {
        return $query->where('is_accepted', false)->whereNull('dismissed_at');
    }
}
