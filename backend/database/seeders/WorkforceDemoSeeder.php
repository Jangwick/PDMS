<?php

namespace Database\Seeders;

use App\Models\WorkforceRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo HR2 history for the seeded @pdms.ph employees: one monthly
 * workforce record per employee for each of the last 12 months, with
 * plausible, varied values (85–98% attendance, occasional lates and leave,
 * a rare unexcused absence), all marked source = 'demo'.
 *
 * Values are deterministic functions of the employee and month, and rows are
 * upserted on the (employee, period, source) dedup key, so it can be run again
 * safely:
 *
 *   php artisan db:seed --class=WorkforceDemoSeeder
 */
class WorkforceDemoSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $now = CarbonImmutable::now();
        $employeeIds = DB::table('employees')
            ->join('users', 'users.id', '=', 'employees.user_id')
            ->where('users.email', 'like', '%@pdms.ph')
            ->orderBy('employees.id')
            ->pluck('employees.id');

        $written = 0;
        foreach ($employeeIds as $employeeId) {
            for ($i = 0; $i < 12; $i++) {
                $row = $this->month($employeeId, $i, $now);

                // Dedup-key dates go in as Carbon: they bind as 'Y-m-d 00:00:00',
                // which is what the date cast stores — a 'Y-m-d' string misses
                // the lookup on SQLite and the insert hits the unique index.
                WorkforceRecord::updateOrCreate(
                    [
                        'employee_id' => $employeeId,
                        'period_start' => CarbonImmutable::parse($row['period_start']),
                        'period_end' => CarbonImmutable::parse($row['period_end']),
                        'source' => 'demo',
                    ],
                    $row
                );
                $written++;
            }
        }

        $this->command?->info(sprintf('%4d workforce records', $written));
    }

    /** One plausible month of HR2 figures; deterministic per employee + month. */
    private function month(int $employeeId, int $monthsAgo, CarbonImmutable $now): array
    {
        // From the 1st: on the 29th-31st plain subMonths() overflows (Nov 30 - 9 months = Mar 2) and skips a month.
        $month = $now->startOfMonth()->subMonths($monthsAgo);
        $periodStart = $month->startOfMonth()->toDateString();
        $periodEnd = $month->endOfMonth()->toDateString();

        // Weekdays in the month = scheduled days.
        $scheduled = 0;
        for ($day = $month->startOfMonth(); $day->lte($month->endOfMonth()); $day = $day->addDay()) {
            if ($day->isWeekday()) {
                $scheduled++;
            }
        }

        $seed = $employeeId * 31 + $monthsAgo * 17;
        $present = (int) round($scheduled * (85 + $seed % 14) / 100); // 85–98% attendance
        $absent = $scheduled - $present;
        $leave = min($absent, ($seed % 7 === 0) ? 2 : (($seed % 5 === 0) ? 1 : 0));
        $unexcused = ($seed % 29 === 0) ? min(1, $absent) : 0; // a rare unexcused absence
        $lates = ($seed % 6 === 0) ? 0 : $seed % 4; // 0–3 lates most months
        $lateMinutes = $lates * (6 + $seed % 25); // 6–30 minutes each
        $overtime = ($seed % 4 === 0) ? ($seed % 8) : 0;

        return [
            'employee_id' => $employeeId,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'scheduled_days' => $scheduled,
            'days_present' => $present,
            'days_absent' => $absent,
            'late_count' => $lates,
            'total_late_minutes' => $lateMinutes,
            'overtime_hours' => $overtime,
            'leave_days' => $leave,
            'unexcused_absences' => $unexcused,
            'disciplinary_actions' => ($seed % 47 === 0) ? 1 : 0,
            'attendance_rate' => round($present / max($scheduled, 1) * 100, 2),
            'source' => 'demo',
            'external_ref' => 'DEMO-'.$employeeId.'-'.$periodStart,
            'received_at' => $now,
            'raw' => ['generator' => 'WorkforceDemoSeeder'],
        ];
    }
}
