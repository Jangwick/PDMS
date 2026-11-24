<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class JobPosition extends Model
{
    use Archivable;
    protected $fillable = [
        'department_id',
        'title',
        'code',
        'description',
        'level',
        'is_active',
        'sort_order',
        'headcount',
        'vacancies',
        'vacant_since',
        'education_requirement',
        'experience_years_required',
    ];

    protected $casts = [
        'headcount' => 'integer',
        'vacancies' => 'integer',
        'vacant_since' => 'date',
        'experience_years_required' => 'integer',
        'gateway_job_posted_at' => 'datetime',
    ];

    protected $appends = ['is_vacant'];

    /** Panel item 8: a position is vacant while it has open seats. */
    public function getIsVacantAttribute(): bool
    {
        return (int) $this->vacancies > 0;
    }

    public function qualifications()
    {
        return $this->hasMany(PositionQualification::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function employees()
    {
        return $this->hasMany(Employee::class);
    }

    public function successionPositions()
    {
        return $this->hasMany(SuccessionPosition::class);
    }
}
