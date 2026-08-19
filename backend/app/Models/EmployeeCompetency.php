<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeCompetency extends Model
{
    protected $fillable = [
        'employee_id',
        'competency_id',
        'proficiency_level',
        'assessed_at',
        'assessed_by',
        'notes',
    ];

    protected $casts = [
        'proficiency_level' => 'integer',
        'assessed_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function competency()
    {
        return $this->belongsTo(Competency::class);
    }

    public function assessor()
    {
        return $this->belongsTo(User::class, 'assessed_by');
    }
}
