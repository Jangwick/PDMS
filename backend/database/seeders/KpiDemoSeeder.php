<?php

namespace Database\Seeders;

use App\Http\Middleware\CacheApiResponse;
use App\Models\Kpi;
use App\Services\KpiCalculator;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sample activity for a demo. Fills the modules the automatic KPIs are
 * calculated from, creates one automatic KPI per source and gives every KPI
 * a history to show.
 *
 * It only adds rows, only for the seeded @example.com accounts, and skips
 * anything that already has data, so it can be run again safely:
 *
 *   php artisan db:seed --class=KpiDemoSeeder
 */
class KpiDemoSeeder extends Seeder
{
    use WithoutModelEvents;

    private const AUTOMATIC = [
        ['name' => 'Goal Progress', 'description' => 'Weighted progress across each employee\'s active and completed goals', 'target_value' => 80, 'unit' => '%', 'frequency' => 'monthly', 'source' => 'goals.progress'],
        ['name' => 'Competency Level', 'description' => 'Average assessed proficiency across each employee\'s competencies', 'target_value' => 4, 'unit' => '/ 5', 'frequency' => 'quarterly', 'source' => 'competency.avg_level'],
        ['name' => 'Course Completion', 'description' => 'Share of enrolled courses each employee has completed', 'target_value' => 75, 'unit' => '%', 'frequency' => 'quarterly', 'source' => 'learning.courses_completed'],
        ['name' => 'Lesson Progress', 'description' => 'Share of lessons each employee has completed in their enrolled courses', 'target_value' => 70, 'unit' => '%', 'frequency' => 'monthly', 'source' => 'learning.lessons_completed'],
        ['name' => 'Training Attendance', 'description' => 'Share of training sessions each employee attended', 'target_value' => 90, 'unit' => '%', 'frequency' => 'quarterly', 'source' => 'training.attendance_rate'],
    ];

    /** Manual KPI name => [first value, latest value, decimals]. */
    private const MANUAL = [
        'Monthly Revenue' => [412000, 486500, 0],
        'Customer Acquisition Cost' => [298, 256, 0],
        'Employee Retention Rate' => [91.5, 94.2, 1],
        'Average Time to Hire' => [41, 32, 0],
        'Code Deployment Frequency' => [6, 9, 0],
        'Bug Escape Rate' => [3.4, 2.1, 1],
        'Customer Satisfaction Score' => [4.1, 4.4, 1],
        'Training Completion Rate' => [72, 86, 0],
        'Sales Conversion Rate' => [18.5, 23.8, 1],
        'Average Response Time' => [3.1, 2.2, 1],
        'Marketing ROI' => [215, 284, 0],
        'System Uptime' => [99.62, 99.87, 2],
        'Employee Engagement Score' => [3.6, 3.9, 1],
        'Cost per Lead' => [64, 52, 0],
        'On-time Project Delivery' => [71, 82, 0],
    ];

    public function run(): void
    {
        $added = DB::transaction(function () {
            $now = CarbonImmutable::now();
            $employees = DB::table('employees')
                ->join('users', 'users.id', '=', 'employees.user_id')
                ->where('users.email', 'like', '%@example.com')
                ->orderBy('employees.id')
                ->get(['employees.id', 'employees.department_id']);
            $ids = $employees->pluck('id');

            return [
                'goal check-ins' => $this->goalCheckIns($ids, $now),
                'lessons completed' => $this->lessonProgress($ids, $now),
                'attendance records' => $this->attendance($ids),
                'competency assessments' => $this->assessments($ids, $now),
                'automatic KPI history rows' => $this->automaticKpis(),
                'manual KPI measurements' => $this->manualHistory($employees),
            ];
        });

        rescue(fn () => CacheApiResponse::flush(), report: false);

        foreach ($added as $label => $count) {
            $this->command?->info(sprintf('%4d %s', $count, $label));
        }
    }

    /** Three rising check-ins for each active goal that has none. */
    private function goalCheckIns(Collection $ids, CarbonImmutable $now): int
    {
        $goals = DB::table('goals')
            ->whereIn('employee_id', $ids)
            ->where('status', 'active')
            ->whereNotIn('id', DB::table('goal_updates')->select('goal_id'))
            ->get(['id', 'employee_id']);

        $rows = [];
        foreach ($goals as $goal) {
            $latest = 35 + ($goal->id * 17) % 55;
            $steps = [[0.35, 6, 'Scope agreed and work started.'], [0.7, 3, 'On track after the mid-point review.'], [1, 1, 'Latest check-in.']];

            foreach ($steps as [$share, $weeksAgo, $note]) {
                $at = $now->subWeeks($weeksAgo);
                $rows[] = ['goal_id' => $goal->id, 'employee_id' => $goal->employee_id, 'progress_percent' => round($latest * $share), 'note' => $note, 'created_at' => $at, 'updated_at' => $at];
            }
        }

        DB::table('goal_updates')->insert($rows);

        return count($rows);
    }

    /**
     * Every lesson for a completed course and part of the lessons for a course
     * in progress. Enrollments not started stay at zero for a live demo.
     */
    private function lessonProgress(Collection $ids, CarbonImmutable $now): int
    {
        $enrollments = DB::table('enrollments')
            ->whereIn('employee_id', $ids)
            ->whereIn('status', ['in_progress', 'completed'])
            ->whereNotIn('id', DB::table('progress')->select('enrollment_id'))
            ->get(['id', 'course_id', 'status', 'completed_at']);

        $lessons = DB::table('lessons')
            ->join('course_modules', 'course_modules.id', '=', 'lessons.course_module_id')
            ->whereIn('course_modules.course_id', $enrollments->pluck('course_id')->unique())
            ->orderBy('course_modules.order_index')->orderBy('course_modules.id')
            ->orderBy('lessons.order_index')->orderBy('lessons.id')
            ->get(['lessons.id', 'course_modules.course_id'])
            ->groupBy('course_id');

        $rows = [];
        foreach ($enrollments as $enrollment) {
            $courseLessons = $lessons->get($enrollment->course_id, collect());
            $total = $courseLessons->count();
            $done = $enrollment->status === 'completed'
                ? $total
                : min($total - 1, max(1, (int) round($total * (0.3 + ($enrollment->id % 4) * 0.15))));
            $at = $enrollment->completed_at ?? $now->subDays(2);

            foreach ($courseLessons->take(max($done, 0)) as $lesson) {
                $rows[] = ['enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id, 'is_completed' => true, 'completed_at' => $at, 'created_at' => $at, 'updated_at' => $at];
            }
        }

        DB::table('progress')->insert($rows);

        return count($rows);
    }

    /** Up to eight more attendees on each completed session, mostly present. */
    private function attendance(Collection $ids): int
    {
        $sessions = DB::table('training_sessions')->where('status', 'completed')->orderBy('id')->get(['id', 'start_time', 'capacity']);
        $recorded = DB::table('attendance')
            ->whereIn('training_session_id', $sessions->pluck('id'))
            ->get(['training_session_id', 'employee_id'])
            ->groupBy('training_session_id');

        $rows = [];
        foreach ($sessions as $session) {
            $taken = $recorded->get($session->id, collect())->pluck('employee_id');
            $seats = max(($session->capacity ?: 8) - $taken->count(), 0);
            $start = CarbonImmutable::parse($session->start_time);
            $attendees = $ids
                ->reject(fn ($id) => $taken->contains($id))
                ->filter(fn ($id) => ($id + $session->id) % 3 === 0)
                ->take(min($seats, 8));

            foreach ($attendees as $employeeId) {
                $roll = ($employeeId * 7 + $session->id * 3) % 10;
                $status = match (true) {
                    $roll === 0 => 'absent',
                    $roll <= 2 => 'late',
                    default => 'present',
                };
                $checkIn = match ($status) {
                    'absent' => null,
                    'late' => $start->addMinutes(12),
                    default => $start,
                };
                $rows[] = ['training_session_id' => $session->id, 'employee_id' => $employeeId, 'status' => $status, 'check_in' => $checkIn, 'created_at' => $start, 'updated_at' => $start];
            }
        }

        DB::table('attendance')->insert($rows);

        return count($rows);
    }

    /** Three assessments, levels 2 to 5, for each employee who has none. */
    private function assessments(Collection $ids, CarbonImmutable $now): int
    {
        $competencies = DB::table('competencies')->orderBy('id')->pluck('id');
        if ($competencies->isEmpty()) {
            return 0;
        }

        $assessed = DB::table('employee_competencies')->whereIn('employee_id', $ids)->distinct()->pluck('employee_id');
        $assessor = DB::table('users')->where('email', 'hr.admin@example.com')->value('id');

        $rows = [];
        foreach ($ids->diff($assessed) as $employeeId) {
            $picks = collect([0, 1, 2])->mapWithKeys(fn ($k) => [$competencies[($employeeId + $k * 5) % $competencies->count()] => $k]);

            foreach ($picks as $competencyId => $k) {
                $at = $now->subDays(7 + (($employeeId + $k) * 11) % 50);
                $rows[] = ['employee_id' => $employeeId, 'competency_id' => $competencyId, 'proficiency_level' => 2 + ($employeeId * 3 + $k * ($employeeId % 3 + 1)) % 4, 'assessed_at' => $at, 'assessed_by' => $assessor, 'created_at' => $at, 'updated_at' => $at];
            }
        }

        DB::table('employee_competencies')->insert($rows);

        return count($rows);
    }

    /**
     * One automatic KPI per source, calculated from the module data, plus three
     * earlier periods of sample history so each employee has a trend.
     */
    private function automaticKpis(): int
    {
        $calculator = app(KpiCalculator::class);
        foreach (self::AUTOMATIC as $kpi) {
            Kpi::firstOrCreate(['source' => $kpi['source']], $kpi + ['is_active' => true]);
        }

        $rows = [];
        foreach (Kpi::where('source', '!=', 'manual')->where('is_active', true)->get() as $kpi) {
            $calculator->backfill($kpi);

            $start = CarbonImmutable::instance($calculator->periodStart($kpi));
            $measurements = DB::table('kpi_measurements')->where('kpi_id', $kpi->id)->get(['employee_id', 'measured_value', 'measured_at']);
            if ($measurements->contains(fn ($row) => $start->gt($row->measured_at))) {
                continue;
            }

            // The current value is real; earlier periods step down from it so the trend rises.
            $scale = $kpi->unit === '%' ? 1 : 0.04;
            foreach ($measurements as $row) {
                foreach ([1, 2, 3] as $back) {
                    $at = $this->stepBack($kpi->frequency, $start, $back);
                    $value = max((float) $row->measured_value - $back * (4 + $row->employee_id % 4 * 2) * $scale, 0);
                    $rows[] = ['kpi_id' => $kpi->id, 'employee_id' => $row->employee_id, 'measured_value' => round($value, 2), 'measured_at' => $at, 'created_at' => $at, 'updated_at' => $at];
                }
            }
        }

        DB::table('kpi_measurements')->insert($rows);

        return count($rows);
    }

    /**
     * A run of past results for each seeded manual KPI, recorded against the
     * first demo employee of its department.
     */
    private function manualHistory(Collection $employees): int
    {
        $kpis = DB::table('kpis')->where('source', 'manual')->whereIn('name', array_keys(self::MANUAL))->get(['id', 'name', 'department_id', 'frequency']);
        $existing = DB::table('kpi_measurements')
            ->whereIn('kpi_id', $kpis->pluck('id'))
            ->get(['kpi_id', 'employee_id', 'measured_at'])
            ->map(fn ($row) => $row->kpi_id.'|'.$row->employee_id.'|'.substr($row->measured_at, 0, 10))
            ->flip();
        $calculator = app(KpiCalculator::class);

        $rows = [];
        foreach ($kpis as $kpi) {
            $owner = $employees->firstWhere('department_id', $kpi->department_id) ?? $employees->first();
            if (! $owner) {
                continue;
            }

            [$first, $latest, $decimals] = self::MANUAL[$kpi->name];
            $points = match ($kpi->frequency) {
                'weekly' => 8,
                'quarterly' => 4,
                default => 6,
            };
            $start = CarbonImmutable::instance($calculator->periodStart((new Kpi)->forceFill(['frequency' => $kpi->frequency])));

            for ($i = 0; $i < $points; $i++) {
                $at = $this->stepBack($kpi->frequency, $start, $points - 1 - $i);
                if ($existing->has($kpi->id.'|'.$owner->id.'|'.$at->toDateString())) {
                    continue;
                }

                // A straight line from the first value to the latest, with a small wobble in between.
                $wobble = $i === $points - 1 ? 0 : ((($kpi->id * 31 + $i * 17) % 7) - 3) / 100;
                $value = $first + ($latest - $first) * ($i / ($points - 1) + $wobble);
                $rows[] = ['kpi_id' => $kpi->id, 'employee_id' => $owner->id, 'measured_value' => round($value, $decimals), 'measured_at' => $at, 'created_at' => $at, 'updated_at' => $at];
            }
        }

        DB::table('kpi_measurements')->insert($rows);

        return count($rows);
    }

    private function stepBack(?string $frequency, CarbonImmutable $from, int $periods): CarbonInterface
    {
        return match ($frequency) {
            'daily' => $from->subDays($periods),
            'weekly' => $from->subWeeks($periods),
            'quarterly' => $from->subQuarters($periods),
            'yearly' => $from->subYears($periods),
            default => $from->subMonths($periods),
        };
    }
}
