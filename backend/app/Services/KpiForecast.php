<?php

namespace App\Services;

use App\Models\Kpi;
use App\Models\KpiMeasurement;
use Illuminate\Support\Collection;

/**
 * Where one employee's KPI value is heading: a straight line through their
 * last few values, carried one period on. Plain arithmetic, no AI.
 */
class KpiForecast
{
    /** Fewer values than this is not a trend. */
    public const MIN_PERIODS = 3;

    /**
     * @param  Collection<int, KpiMeasurement>  $history  one employee's measurements of one KPI, in any order
     */
    public static function for(Kpi $kpi, Collection $history): ?array
    {
        // ponytail: treats the values as evenly spaced, which holds for automatic KPIs (one row per
        // period); weight by date if hand-entered KPIs with irregular dates need a better forecast.
        $values = $history
            ->sortBy([['measured_at', 'asc'], ['id', 'asc']])
            ->take(-6)
            ->map(fn (KpiMeasurement $measurement) => (float) $measurement->measured_value)
            ->values();
        $count = $values->count();

        if ($count < self::MIN_PERIODS) {
            return null;
        }

        // Least squares: the slope is how much the value moves per period.
        $meanX = ($count - 1) / 2;
        $meanY = $values->avg();
        $slope = $values->map(fn (float $y, int $x) => ($x - $meanX) * ($y - $meanY))->sum()
            / $values->keys()->sum(fn (int $x) => ($x - $meanX) ** 2);
        $projected = max(0, $meanY + $slope * ($count - $meanX));

        // A percentage or a proficiency level cannot grow past its scale.
        $ceiling = match (Kpi::SOURCES[$kpi->source]['unit'] ?? null) {
            '%' => 100,
            '/ 5' => 5,
            default => null,
        };
        if ($ceiling !== null) {
            $projected = min($projected, $ceiling);
        }

        return [
            'periods' => $count,
            'trend_per_period' => round($slope, 2),
            'projected_next' => round($projected, 2),
            'projected_percent_of_target' => $kpi->attainment($projected),
            'at_risk' => $kpi->meetsTarget($projected) === false,
        ];
    }
}
