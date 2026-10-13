<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class SuccessorPool extends Model
{
    use Archivable;
    protected $table = 'successor_pools';

    protected $fillable = [
        'succession_position_id',
        'employee_id',
        'readiness_level',
        'status',
        'notes',
        'added_by',
        'basis',
        'basis_calculated_at',
        'override_reason',
    ];

    protected $casts = [
        'basis' => 'array',
        'basis_calculated_at' => 'datetime',
    ];

    public function successionPosition()
    {
        return $this->belongsTo(SuccessionPosition::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
