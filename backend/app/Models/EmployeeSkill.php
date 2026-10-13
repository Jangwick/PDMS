<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One employee's assessed level on one skill, with the evidence behind it.
 */
class EmployeeSkill extends Model
{
    use Archivable, HasFactory;

    protected $fillable = [
        'employee_id',
        'skill_id',
        'level',
        'assessed_at',
        'assessed_by',
        'evidence',
    ];

    protected $casts = [
        'level' => 'integer',
        'assessed_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function skill()
    {
        return $this->belongsTo(Skill::class);
    }

    public function assessor()
    {
        return $this->belongsTo(User::class, 'assessed_by');
    }
}
