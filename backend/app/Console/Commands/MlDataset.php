<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\PerformanceCycle;
use App\Models\PerformanceReview;
use App\Services\Ml\FeatureBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Phase 6: the real dataset — one row per employee per completed
 * (status = closed) performance cycle, features computed as of the cycle's
 * end date. Writes ml/datasets/employee-features.csv; rerun to overwrite.
 *
 * Output directory: PDMS_ML_DATASETS_DIR, default base_path('ml/datasets').
 */
class MlDataset extends Command
{
    protected $signature = 'pdms:ml-dataset';

    protected $description = 'Write ml/datasets/employee-features.csv from the live records (one row per employee per closed cycle)';

    public function handle(FeatureBuilder $features): int
    {
        $cycles = PerformanceCycle::where('status', 'closed')->orderBy('end_date')->orderBy('id')->get();
        if ($cycles->isEmpty()) {
            $this->warn('No closed performance cycles — nothing to export.');

            return self::SUCCESS;
        }

        $dir = env('PDMS_ML_DATASETS_DIR') ?: base_path('ml/datasets');
        is_dir($dir) || mkdir($dir, 0755, true);
        $path = $dir.DIRECTORY_SEPARATOR.'employee-features.csv';

        $employees = Employee::with(['department', 'jobPosition', 'competencies', 'skills'])->orderBy('id')->get();
        // A cycle later than the current one in end_date order is its "next" cycle.
        $allCycles = PerformanceCycle::orderBy('end_date')->orderBy('id')->get();

        $handle = fopen($path, 'w');
        fputcsv($handle, FeatureBuilder::HEADER);

        $rows = 0;
        $labelled = 0;
        $banded = 0;
        foreach ($cycles as $cycle) {
            $end = Carbon::parse($cycle->end_date)->endOfDay();
            $next = $allCycles->first(
                fn (PerformanceCycle $later) => $later->id !== $cycle->id && $later->end_date->gt($cycle->end_date)
            );

            foreach ($employees as $employee) {
                // Nobody was employed yet — as-of features would all be noise.
                if ($employee->hire_date && $employee->hire_date->gt($end)) {
                    continue;
                }

                $readiness = $features->readinessLabel($employee, $end);
                $band = $this->nextBand($employee, $next);

                fputcsv($handle, array_merge(
                    [$employee->employee_code, $cycle->name, 'real'],
                    $features->orderedValues($features->forEmployee($employee, $end)),
                    [$readiness ?? '', $band ?? ''],
                ));
                $rows++;
                $readiness !== null && $labelled++;
                $band !== null && $banded++;
            }
        }
        fclose($handle);

        $this->info("Wrote {$rows} rows across {$cycles->count()} closed cycle(s) to {$path}");
        $this->line("  readiness_level labelled: {$labelled} (".($rows - $labelled).' unlabelled)');
        $this->line("  next_performance_band labelled: {$banded} (".($rows - $banded).' unlabelled)');

        return self::SUCCESS;
    }

    /**
     * The next cycle's review score for this employee, banded:
     * <60 needs_attention, 60–79 on_track, ≥80 strong. Null when there is
     * no later cycle or no review/score in it.
     */
    private function nextBand(Employee $employee, ?PerformanceCycle $next): ?string
    {
        if (! $next) {
            return null;
        }

        $score = PerformanceReview::where('performance_cycle_id', $next->id)
            ->where('employee_id', $employee->id)
            ->value('overall_score');

        if ($score === null) {
            return null;
        }

        return (float) $score < 60 ? 'needs_attention' : ((float) $score < 80 ? 'on_track' : 'strong');
    }
}
