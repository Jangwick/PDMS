<?php

namespace App\Console\Commands;

use App\Services\Ml\FeatureBuilder;
use Illuminate\Console\Command;

/**
 * Phase 6: a clearly labelled SYNTHETIC dataset (source=synthetic) for the
 * small demo database. Every figure is derived from a latent per-row
 * "quality" score plus seeded noise — the full generative rules are written
 * down in ml/datasets/DATA-DICTIONARY.md so the panel can judge the basis.
 *
 * Deterministic: mt_srand(--seed) before the first draw, then a fixed draw
 * order per row, so the same seed always writes the same file.
 *
 * Output directory: PDMS_ML_DATASETS_DIR, default base_path('ml/datasets').
 */
class MlSynthesize extends Command
{
    protected $signature = 'pdms:ml-synthesize {--rows=3000 : Rows to generate} {--seed=42 : RNG seed — same seed, same file}';

    protected $description = 'Write ml/datasets/synthetic-v1.csv — a clearly labelled synthetic training set';

    /** Scheduled working days the synthetic year assumes (22/month × 12). */
    private const SCHEDULED_DAYS = 264;

    private const DEPARTMENTS = [
        'Operations' => 20, 'Production' => 25, 'Quality' => 12, 'Maintenance' => 10,
        'Warehouse' => 10, 'HR' => 8, 'Sales' => 10, 'Admin' => 5,
    ];

    public function handle(): int
    {
        $rows = max(1, (int) $this->option('rows'));
        mt_srand((int) $this->option('seed'));

        $dir = env('PDMS_ML_DATASETS_DIR') ?: base_path('ml/datasets');
        is_dir($dir) || mkdir($dir, 0755, true);
        $path = $dir.DIRECTORY_SEPARATOR.'synthetic-v1.csv';

        $handle = fopen($path, 'w');
        fputcsv($handle, FeatureBuilder::HEADER);

        $balance = ['readiness_level' => [], 'next_performance_band' => []];
        for ($i = 1; $i <= $rows; $i++) {
            [$features, $readiness, $band] = $this->generateRow();
            fputcsv($handle, array_merge(
                [sprintf('SYN-%05d', $i), 'synthetic-v1', 'synthetic'],
                array_map(fn (string $k) => $features[$k], FeatureBuilder::FEATURES),
                [$readiness, $band],
            ));
            $balance['readiness_level'][$readiness] = ($balance['readiness_level'][$readiness] ?? 0) + 1;
            $balance['next_performance_band'][$band] = ($balance['next_performance_band'][$band] ?? 0) + 1;
        }
        fclose($handle);

        $this->info("Wrote {$rows} synthetic rows (seed ".$this->option('seed').") to {$path}");
        foreach ($balance as $label => $counts) {
            arsort($counts);
            $this->line('  '.$label.': '.collect($counts)->map(fn ($n, $c) => "{$c}={$n}")->implode(', '));
        }

        return self::SUCCESS;
    }

    /**
     * One synthetic employee record: latent quality q ~ N(0.60, 0.20)
     * clipped to (0.03, 0.99), then each feature = a documented function of
     * q plus Gaussian noise. See DATA-DICTIONARY.md for the full rules.
     *
     * @return array{0: array<string, int|float|string>, 1: string, 2: string}
     */
    private function generateRow(): array
    {
        $q = min(0.99, max(0.03, $this->normal(0.60, 0.20)));

        $competencyAvg = round($this->clip(1 + $q * 4 + $this->normal(0, 0.35), 1, 5), 2);
        $positionFit = (int) round($this->clip($q * 100 + $this->normal(0, 12), 0, 100));
        $skillsAvg = round($this->clip(1 + $q * 4 + $this->normal(0, 0.40), 1, 5), 2);
        $goalCompletion = round($this->clip($q * 100 + $this->normal(0, 14), 0, 100), 2);
        $kpiAttainment = round($this->clip(35 + $q * 75 + $this->normal(0, 15), 0, 160), 2);
        $trainings = max(0, (int) round($q * 5 + $this->normal(0, 1.5)));
        $examsTaken = max(0, (int) round(1 + $q * 3 + $this->normal(0, 0.8)));
        $examsPassed = 0;
        $passProbability = $this->clip(0.35 + 0.55 * $q, 0.05, 0.95);
        for ($a = 0; $a < $examsTaken; $a++) {
            $this->uniform() < $passProbability && $examsPassed++;
        }
        $courses = max(0, (int) round($q * 4 + $this->normal(0, 1.2)));
        $recognitions = max(0, (int) round($q * 3 - 0.6 + $this->normal(0, 0.9)));
        $attendanceRate = round($this->clip(76 + $q * 23 + $this->normal(0, 3.5), 70, 99.5), 2);
        $lateCount = max(0, (int) round((1 - $q) * 16 + $this->normal(0, 2.5)));
        $unexcused = max(0, (int) round((1 - $q) * 4 - 0.7 + $this->normal(0, 0.9)));
        $leaveDays = max(0, (int) round(6 + (1 - $q) * 3 + $this->normal(0, 4)));
        $tenureMonths = max(1, min(96, (int) round(3 + $this->uniform() * 93)));
        $department = $this->weightedPick(self::DEPARTMENTS);
        $seniority = 0.25 * $q + 0.35 * min($tenureMonths / 72, 1) + 0.40 * $this->uniform();
        $positionLevel = $seniority > 0.62 ? 'Senior' : ($seniority > 0.38 ? 'Mid' : 'Junior');

        // readiness_level — mirrors ReadinessService weights (fit 40 /
        // performance 25 / workforce 20 / tenure 15) and thresholds, with
        // ~10% of labels flipped to a random other class as noise.
        $performance = 0.6 * $goalCompletion + 0.4 * min($kpiAttainment, 100);
        $latesPerDay = $lateCount / self::SCHEDULED_DAYS;
        $tardiness = $latesPerDay <= 0.05 ? 100 : ($latesPerDay <= 0.10 ? 80 : ($latesPerDay <= 0.20 ? 50 : 20));
        $unexcusedScore = $unexcused === 0 ? 100 : ($unexcused <= 2 ? 50 : 0);
        $workforce = 0.6 * $attendanceRate + 0.25 * $tardiness + 0.15 * $unexcusedScore;
        $tenureScore = $tenureMonths >= 36 ? 100 : ($tenureMonths >= 18 ? 60 : 30); // vs a 3-year requirement
        $score = 0.40 * $positionFit + 0.25 * $performance + 0.20 * $workforce + 0.15 * $tenureScore;
        $readiness = $score >= 80 ? 'ready' : ($score >= 60 ? 'high_potential' : 'not_ready');
        if ($this->uniform() < 0.10) {
            $others = array_values(array_diff(FeatureBuilder::READINESS_LEVELS, [$readiness]));
            $readiness = $others[array_rand($others)];
        }

        // next_performance_band — the performance-ish features plus noise.
        $nextScore = $this->clip(0.45 * $goalCompletion + 0.35 * min($kpiAttainment, 100)
            + 0.20 * $attendanceRate + $this->normal(0, 8), 0, 110);
        $band = $nextScore < 60 ? 'needs_attention' : ($nextScore < 80 ? 'on_track' : 'strong');

        return [[
            'competency_avg' => $competencyAvg,
            'position_fit' => $positionFit,
            'skills_avg' => $skillsAvg,
            'goal_completion_pct' => $goalCompletion,
            'kpi_attainment_pct' => $kpiAttainment,
            'trainings_attended' => $trainings,
            'exams_passed' => $examsPassed,
            'exams_taken' => $examsTaken,
            'courses_completed' => $courses,
            'recognitions_received' => $recognitions,
            'attendance_rate' => $attendanceRate,
            'late_count' => $lateCount,
            'unexcused_absences' => $unexcused,
            'leave_days' => $leaveDays,
            'tenure_months' => $tenureMonths,
            'department' => $department,
            'position_level' => $positionLevel,
        ], $readiness, $band];
    }

    /** Uniform(0,1) on the seeded stream. */
    private function uniform(): float
    {
        return mt_rand() / mt_getrandmax();
    }

    /** Box–Muller Gaussian on the seeded stream (second variate discarded). */
    private function normal(float $mean, float $sd): float
    {
        $u1 = max($this->uniform(), 1e-9);
        $u2 = $this->uniform();

        return $mean + $sd * sqrt(-2 * log($u1)) * cos(2 * M_PI * $u2);
    }

    private function clip(float $value, float $min, float $max): float
    {
        return min($max, max($min, $value));
    }

    /** Draw a key from a [key => weight] map on the seeded stream. */
    private function weightedPick(array $weights): string
    {
        $draw = $this->uniform() * array_sum($weights);
        foreach ($weights as $key => $weight) {
            if (($draw -= $weight) < 0) {
                return $key;
            }
        }

        return (string) array_key_last($weights);
    }
}
