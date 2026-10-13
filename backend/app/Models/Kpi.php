<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use Illuminate\Database\Eloquent\Model;

class Kpi extends Model
{
    use Archivable;
    /**
     * Module metrics a KPI can be calculated from. The part before the dot is
     * the module; KpiCalculator holds the formula for each key.
     */
    public const SOURCES = [
        'goals.progress' => ['label' => 'Goal progress', 'module' => 'Goals', 'unit' => '%'],
        'goals.completed' => ['label' => 'Goals completed', 'module' => 'Goals', 'unit' => '%'],
        'competency.avg_level' => ['label' => 'Average proficiency level', 'module' => 'Competency', 'unit' => '/ 5'],
        'learning.courses_completed' => ['label' => 'Courses completed', 'module' => 'Learning', 'unit' => '%'],
        'learning.lessons_completed' => ['label' => 'Lessons completed', 'module' => 'Learning', 'unit' => '%'],
        'training.attendance_rate' => ['label' => 'Training attendance rate', 'module' => 'Training', 'unit' => '%'],
    ];

    /** Which side of the target is the good one. */
    public const DIRECTIONS = ['higher', 'lower'];

    protected $fillable = [
        'name',
        'description',
        'department_id',
        'target_value',
        'direction',
        'unit',
        'frequency',
        'source',
        'is_active',
    ];

    protected $attributes = [
        'source' => 'manual',
        'direction' => 'higher',
    ];

    protected $casts = [
        'target_value' => 'decimal:2',
        'is_active' => 'boolean',
        'calculated_at' => 'datetime',
    ];

    public function isSourced(): bool
    {
        return isset(self::SOURCES[$this->source]);
    }

    /** Null when the KPI has no target to meet. */
    public function meetsTarget(float $value): ?bool
    {
        $target = (float) $this->target_value;

        if ($target <= 0) {
            return null;
        }

        return $this->direction === 'lower' ? $value <= $target : $value >= $target;
    }

    /**
     * How much of the target a value meets, in percent. For a "lower is
     * better" KPI (a cost, a response time) anything at or under the target
     * is 100; above it, the share shrinks as the value grows.
     */
    public function attainment(float $value): ?float
    {
        $target = (float) $this->target_value;

        if ($target <= 0) {
            return null;
        }

        if ($this->direction === 'lower') {
            return $value <= $target ? 100.0 : round($target / $value * 100, 1);
        }

        return round($value / $target * 100, 1);
    }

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
