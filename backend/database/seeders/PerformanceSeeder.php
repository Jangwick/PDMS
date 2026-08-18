<?php

namespace Database\Seeders;

use App\Models\PerformanceCycle;
use App\Models\PerformanceReview;
use Illuminate\Database\Seeder;

class PerformanceSeeder extends Seeder
{
    public function run(): void
    {
        // Create performance cycles
        $cycles = [
            ['name' => 'H1 2026 Performance Review', 'start_date' => '2026-01-01', 'end_date' => '2026-06-30', 'status' => 'closed', 'created_by' => 1],
            ['name' => 'Q3 2026 Mid-Year Check-in', 'start_date' => '2026-07-01', 'end_date' => '2026-09-30', 'status' => 'active', 'created_by' => 1],
            ['name' => 'Annual 2026 Performance Review', 'start_date' => '2026-10-01', 'end_date' => '2026-12-31', 'status' => 'planning', 'created_by' => 1],
            ['name' => 'H1 2025 Performance Review', 'start_date' => '2025-01-01', 'end_date' => '2025-06-30', 'status' => 'closed', 'created_by' => 1],
        ];

        $cycleIds = [];
        foreach ($cycles as $cycle) {
            $c = PerformanceCycle::create($cycle);
            $cycleIds[] = $c->id;
        }

        // Create performance reviews
        // H1 2026 (cycle 1) - completed reviews for employees 1-10
        $reviews = [
            // Cycle 1 (H1 2026 - closed) - 10 completed reviews
            ['cycle' => 0, 'employee_id' => 5, 'manager_id' => 3, 'status' => 'completed', 'score' => 88.5, 'summary' => 'Excellent performance. Delivered multiple key features on time and mentored junior team members.'],
            ['cycle' => 0, 'employee_id' => 6, 'manager_id' => 3, 'status' => 'completed', 'score' => 82.0, 'summary' => 'Strong technical contributions. Needs to improve communication with cross-functional teams.'],
            ['cycle' => 0, 'employee_id' => 7, 'manager_id' => 3, 'status' => 'completed', 'score' => 75.5, 'summary' => 'Good progress on technical skills. Needs more initiative on project ownership.'],
            ['cycle' => 0, 'employee_id' => 8, 'manager_id' => 4, 'status' => 'completed', 'score' => 91.0, 'summary' => 'Outstanding sales performance, exceeded quota by 30%.'],
            ['cycle' => 0, 'employee_id' => 9, 'manager_id' => 4, 'status' => 'completed', 'score' => 78.0, 'summary' => 'Solid sales results. Needs to improve pipeline management.'],
            ['cycle' => 0, 'employee_id' => 10, 'manager_id' => 3, 'status' => 'completed', 'score' => 85.0, 'summary' => 'Great technical growth. AWS certification progress on track.'],
            ['cycle' => 0, 'employee_id' => 2, 'manager_id' => 1, 'status' => 'completed', 'score' => 93.5, 'summary' => 'Exceptional HR leadership. Compliance audit passed with zero findings.'],
            ['cycle' => 0, 'employee_id' => 11, 'manager_id' => 20, 'status' => 'completed', 'score' => 79.0, 'summary' => 'Good marketing campaign results. Needs more data-driven approach.'],
            ['cycle' => 0, 'employee_id' => 15, 'manager_id' => 21, 'status' => 'completed', 'score' => 87.0, 'summary' => 'Excellent customer retention metrics. Strong relationship builder.'],
            ['cycle' => 0, 'employee_id' => 19, 'manager_id' => 3, 'status' => 'completed', 'score' => 81.5, 'summary' => 'Improved test coverage significantly. Needs more automation skills.'],

            // Cycle 2 (Q3 2026 - active) - mix of statuses
            ['cycle' => 1, 'employee_id' => 5, 'manager_id' => 3, 'status' => 'manager_review', 'score' => null, 'summary' => null],
            ['cycle' => 1, 'employee_id' => 6, 'manager_id' => 3, 'status' => 'self_review', 'score' => null, 'summary' => null],
            ['cycle' => 1, 'employee_id' => 7, 'manager_id' => 3, 'status' => 'self_review', 'score' => null, 'summary' => null],
            ['cycle' => 1, 'employee_id' => 8, 'manager_id' => 4, 'status' => 'manager_review', 'score' => null, 'summary' => null],
            ['cycle' => 1, 'employee_id' => 9, 'manager_id' => 4, 'status' => 'pending', 'score' => null, 'summary' => null],
            ['cycle' => 1, 'employee_id' => 10, 'manager_id' => 3, 'status' => 'self_review', 'score' => null, 'summary' => null],
            ['cycle' => 1, 'employee_id' => 2, 'manager_id' => 1, 'status' => 'completed', 'score' => 90.0, 'summary' => 'Continued strong HR performance. 360-feedback system rollout on track.'],
            ['cycle' => 1, 'employee_id' => 11, 'manager_id' => 20, 'status' => 'pending', 'score' => null, 'summary' => null],
            ['cycle' => 1, 'employee_id' => 15, 'manager_id' => 21, 'status' => 'self_review', 'score' => null, 'summary' => null],
            ['cycle' => 1, 'employee_id' => 19, 'manager_id' => 3, 'status' => 'manager_review', 'score' => null, 'summary' => null],
            ['cycle' => 1, 'employee_id' => 12, 'manager_id' => 1, 'status' => 'pending', 'score' => null, 'summary' => null],
            ['cycle' => 1, 'employee_id' => 18, 'manager_id' => 20, 'status' => 'self_review', 'score' => null, 'summary' => null],
        ];

        foreach ($reviews as $r) {
            PerformanceReview::create([
                'performance_cycle_id' => $cycleIds[$r['cycle']],
                'employee_id' => $r['employee_id'],
                'manager_id' => $r['manager_id'],
                'status' => $r['status'],
                'overall_score' => $r['score'],
                'summary' => $r['summary'],
            ]);
        }
    }
}
