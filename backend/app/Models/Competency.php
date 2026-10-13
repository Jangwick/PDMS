<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class Competency extends Model
{
    use Archivable;
    protected $fillable = [
        'competency_category_id',
        'name',
        'description',
        'proficiency_levels',
        'is_active',
    ];

    protected $casts = [
        'proficiency_levels' => 'array',
    ];

    public function category()
    {
        return $this->belongsTo(CompetencyCategory::class, 'competency_category_id');
    }

    public function levelCriteria()
    {
        return $this->hasMany(CompetencyLevelCriteria::class)->orderBy('level');
    }

    public function skills()
    {
        return $this->hasMany(Skill::class);
    }

    public function employeeCompetencies()
    {
        return $this->hasMany(EmployeeCompetency::class);
    }
}
