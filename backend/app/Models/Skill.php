<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A skill that sits under a competency; employees are rated per skill.
 */
class Skill extends Model
{
    use Archivable, HasFactory;

    protected $fillable = [
        'competency_id',
        'name',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function competency()
    {
        return $this->belongsTo(Competency::class);
    }

    public function employeeSkills()
    {
        return $this->hasMany(EmployeeSkill::class);
    }
}
