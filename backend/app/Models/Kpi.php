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
        'is_active' => 'boolean',
    ];

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function measurements()
    {
        return $this->hasMany(KpiMeasurement::class);
    }

    public function latestMeasurement()
    {
        return $this->hasOne(KpiMeasurement::class)->latestOfMany('measured_at');
    }
}
