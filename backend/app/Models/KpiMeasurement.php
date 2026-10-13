<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KpiMeasurement extends Model
{
    protected $fillable = [
        'kpi_id',
        'employee_id',
        'measured_value',
        'measured_at',
        'notes',
    ];

    protected $casts = [
        'measured_value' => 'decimal:2',
        'measured_at' => 'datetime',
        'ai_insight_at' => 'datetime',
        'data_points' => 'integer',
    ];

    public function kpi()
    {
        return $this->belongsTo(Kpi::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
