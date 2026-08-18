<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Kpi extends Model
{
    protected $fillable = [
        'name',
        'description',
        'department_id',
        'target_value',
        'unit',
        'frequency',
        'is_active',
    ];

    protected $casts = [
        'target_value' => 'decimal:2',
    ];

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function measurements()
    {
        return $this->hasMany(KpiMeasurement::class);
    }
}
