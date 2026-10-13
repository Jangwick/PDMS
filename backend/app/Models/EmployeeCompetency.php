<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class EmployeeCompetency extends Model
{
    use Archivable;
    protected $fillable = [
        'employee_id',
        'competency_id',
        'proficiency_level',
        'assessed_at',
        'assessed_by',
        'notes',
        'criteria_version',
        'suggested_level',
    ];

    protected $casts = [
        'proficiency_level' => 'integer',
        'assessed_at' => 'datetime',
        'certified_at' => 'datetime',
        'suggested_level' => 'integer',
    ];

    /** Lowest assessed level (of 5) an Admin may certify: Advanced. */
    public const CERTIFIABLE_LEVEL = 4;

    public function certifier()
    {
        return $this->belongsTo(User::class, 'certified_by');
    }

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
