<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One employee's HR2/Workforce figures for one period from one source.
 * The (employee, period, source) unique key makes every ingest path
 * idempotent: re-sending the same period updates the row in place.
 */
class WorkforceRecord extends Model
{
    use HasFactory;

    public const SOURCES = ['hr2_api', 'csv_import', 'manual', 'demo'];

    protected $fillable = [
        'employee_id',
        'period_start',
        'period_end',
        'scheduled_days',
        'days_present',
        'days_absent',
        'late_count',
        'total_late_minutes',
        'overtime_hours',
        'leave_days',
        'unexcused_absences',
        'disciplinary_actions',
        'attendance_rate',
        'source',
        'external_ref',
        'received_at',
        'raw',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'overtime_hours' => 'decimal:2',
        'attendance_rate' => 'decimal:2',
        'received_at' => 'datetime',
        'raw' => 'array',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
