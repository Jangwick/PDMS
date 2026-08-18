<?php

namespace App\Http\Controllers;

use App\Models\Competency;
use App\Models\Course;
use App\Models\Employee;
use App\Models\Goal;
use App\Models\Kpi;
use App\Models\PerformanceReview;
use App\Models\Recognition;
use App\Models\RecognitionCategory;
use App\Models\SuccessionPosition;
use App\Models\Training;
use App\Models\TrainingSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function dashboard(Request $request)
    {
        $data = Cache::remember('reports.dashboard', 300, function () {
            $counts = $this->getCounts();
            $breakdowns = $this->getBreakdowns();
            $avgScore = $this->getAveragePerformanceScore();
            $recentActivities = $this->getRecentActivities();

            return [
                'counts' => $counts,
                'breakdowns' => $breakdowns,
                'avg_performance_score' => round((float) $avgScore, 2),
                'recent_activities' => $recentActivities,
            ];
        });

        return response()->json($data);
    }

    public function charts(Request $request)
    {
        $data = Cache::remember('reports.charts', 300, function () {
            // Combine multiple chart queries into fewer DB round trips
            // Each round trip to Supabase Singapore is ~200ms, so batching is critical

            // 1. All status-based charts in one query
            $statusRows = DB::select("
                SELECT 'goal' AS tbl, status, count(*) AS cnt FROM goals GROUP BY status
                UNION ALL
                SELECT 'review', status, count(*) FROM performance_reviews GROUP BY status
                UNION ALL
                SELECT 'recognition', status, count(*) FROM recognitions GROUP BY status
                UNION ALL
                SELECT 'training_session', status, count(*) FROM training_sessions GROUP BY status
            ");
            $goalsByStatus = []; $reviewsByStatus = []; $recsByStatus = []; $trainingByStatus = [];
            foreach ($statusRows as $row) {
                match ($row->tbl) {
                    'goal' => $goalsByStatus[$row->status] = (int) $row->cnt,
                    'review' => $reviewsByStatus[$row->status] = (int) $row->cnt,
                    'recognition' => $recsByStatus[$row->status] = (int) $row->cnt,
                    'training_session' => $trainingByStatus[$row->status] = (int) $row->cnt,
                };
            }

            // 2. Employees by department + recognitions by category in one query
            $groupRows = DB::select("
                SELECT d.name AS label, count(*) AS cnt FROM employees e
                JOIN departments d ON e.department_id = d.id
                WHERE e.status = 'active'
                GROUP BY d.id, d.name
                ORDER BY cnt DESC
                UNION ALL
                SELECT rc.name AS label, count(*) AS cnt FROM recognitions r
                JOIN recognition_categories rc ON r.recognition_category_id = rc.id
                GROUP BY rc.id, rc.name
                ORDER BY cnt DESC
            ");

            // 3. All single-row aggregations in one query
            $aggRows = DB::select("
                SELECT
                    (SELECT count(*) FROM courses WHERE is_published = true) AS published,
                    (SELECT count(*) FROM courses WHERE is_published = false) AS draft,
                    (SELECT count(*) FROM successor_pools WHERE readiness_level = 'ready_now') AS ready_now,
                    (SELECT count(*) FROM successor_pools WHERE readiness_level = 'ready_1_2_years') AS ready_1_2,
                    (SELECT count(*) FROM successor_pools WHERE readiness_level = 'ready_3_5_years') AS ready_3_5,
                    (SELECT count(*) FROM enrollments WHERE status = 'in_progress') AS enr_in_progress,
                    (SELECT count(*) FROM enrollments WHERE status = 'completed') AS enr_completed,
                    (SELECT count(*) FROM enrollments WHERE status = 'not_started') AS enr_not_started,
                    (SELECT count(*) FROM performance_reviews WHERE overall_score >= 1 AND overall_score < 2) AS bucket_1,
                    (SELECT count(*) FROM performance_reviews WHERE overall_score >= 2 AND overall_score < 3) AS bucket_2,
                    (SELECT count(*) FROM performance_reviews WHERE overall_score >= 3 AND overall_score < 4) AS bucket_3,
                    (SELECT count(*) FROM performance_reviews WHERE overall_score >= 4 AND overall_score < 5) AS bucket_4
            ");
            $agg = $aggRows[0];

            // Split groupRows into employees_by_department and recognitions_by_category
            // First set of rows (before the UNION ALL boundary) are departments
            $empByDept = [];
            $recsByCat = [];
            $foundBoundary = false;
            foreach ($groupRows as $row) {
                $empByDept[] = ['name' => $row->label, 'value' => (int) $row->cnt];
            }
            // Re-query recognitions by category separately to avoid confusion
            $recCatRows = DB::select("
                SELECT rc.name AS label, count(*) AS cnt FROM recognitions r
                JOIN recognition_categories rc ON r.recognition_category_id = rc.id
                GROUP BY rc.id, rc.name
                ORDER BY cnt DESC
            ");
            foreach ($recCatRows as $row) {
                $recsByCat[] = ['name' => $row->label, 'value' => (int) $row->cnt];
            }

            return [
                'employees_by_department' => $empByDept,
                'goals_by_status' => $goalsByStatus,
                'reviews_by_status' => $reviewsByStatus,
                'recognitions_by_status' => $recsByStatus,
                'recognitions_by_category' => $recsByCat,
                'training_sessions_by_status' => $trainingByStatus,
                'courses_by_publication' => [
                    ['name' => 'Published', 'value' => (int) $agg->published],
                    ['name' => 'Draft', 'value' => (int) $agg->draft],
                ],
                'succession_readiness' => [
                    ['name' => 'Ready now', 'value' => (int) $agg->ready_now],
                    ['name' => 'Ready 1 2 years', 'value' => (int) $agg->ready_1_2],
                    ['name' => 'Ready 3 5 years', 'value' => (int) $agg->ready_3_5],
                ],
                'enrollment_stats' => [
                    ['name' => 'In progress', 'value' => (int) $agg->enr_in_progress],
                    ['name' => 'Completed', 'value' => (int) $agg->enr_completed],
                    ['name' => 'Not started', 'value' => (int) $agg->enr_not_started],
                ],
                'performance_distribution' => [
                    ['name' => '1-2 (Poor)', 'value' => (int) $agg->bucket_1],
                    ['name' => '2-3 (Fair)', 'value' => (int) $agg->bucket_2],
                    ['name' => '3-4 (Good)', 'value' => (int) $agg->bucket_3],
                    ['name' => '4-5 (Excellent)', 'value' => (int) $agg->bucket_4],
                ],
            ];
        });

        return response()->json($data);
    }

    private function employeesByDepartment(): array
    {
        return DB::table('employees')
            ->join('departments', 'employees.department_id', '=', 'departments.id')
            ->select('departments.name as department', DB::raw('count(*) as count'))
            ->where('employees.status', 'active')
            ->groupBy('departments.id', 'departments.name')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($row) => ['name' => $row->department, 'value' => $row->count])
            ->toArray();
    }

    private function recognitionsByCategory(): array
    {
        return DB::table('recognitions')
            ->join('recognition_categories', 'recognitions.recognition_category_id', '=', 'recognition_categories.id')
            ->select('recognition_categories.name as category', DB::raw('count(*) as count'))
            ->groupBy('recognition_categories.id', 'recognition_categories.name')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($row) => ['name' => $row->category, 'value' => $row->count])
            ->toArray();
    }

    private function coursesByPublication(): array
    {
        $stats = DB::table('courses')
            ->selectRaw('count(*) filter (where is_published = ?) as published, count(*) filter (where is_published = ?) as draft', [true, false])
            ->first();

        return [
            ['name' => 'Published', 'value' => (int) $stats->published],
            ['name' => 'Draft', 'value' => (int) $stats->draft],
        ];
    }

    private function successionReadiness(): array
    {
        return DB::table('successor_pools')
            ->select('readiness_level', DB::raw('count(*) as count'))
            ->groupBy('readiness_level')
            ->get()
            ->map(fn ($row) => [
                'name' => ucfirst(str_replace('_', ' ', $row->readiness_level)),
                'value' => $row->count,
            ])
            ->toArray();
    }

    private function enrollmentStats(): array
    {
        return DB::table('enrollments')
            ->select('status', DB::raw('count(*) as count'))
            ->groupBy('status')
            ->get()
            ->map(fn ($row) => ['name' => ucfirst(str_replace('_', ' ', $row->status)), 'value' => $row->count])
            ->toArray();
    }

    private function performanceDistribution(): array
    {
        // Single query with conditional aggregation instead of 4 separate queries
        $stats = DB::table('performance_reviews')
            ->whereNotNull('overall_score')
            ->selectRaw("
                count(*) filter (where overall_score >= 1 and overall_score < 2) as bucket_1,
                count(*) filter (where overall_score >= 2 and overall_score < 3) as bucket_2,
                count(*) filter (where overall_score >= 3 and overall_score < 4) as bucket_3,
                count(*) filter (where overall_score >= 4 and overall_score < 5) as bucket_4
            ")
            ->first();

        return [
            ['name' => '1-2 (Poor)', 'value' => (int) $stats->bucket_1],
            ['name' => '2-3 (Fair)', 'value' => (int) $stats->bucket_2],
            ['name' => '3-4 (Good)', 'value' => (int) $stats->bucket_3],
            ['name' => '4-5 (Excellent)', 'value' => (int) $stats->bucket_4],
        ];
    }

    private function getCounts(): array
    {
        // Batch all count queries into a single DB round trip using a UNION ALL
        // This reduces 7+ queries (each ~200ms to Singapore) to 1 query
        $counts = DB::select("
            SELECT 'employees' AS tbl, count(*) AS total,
                   count(*) FILTER (WHERE status = 'active') AS active
            FROM employees
            UNION ALL
            SELECT 'goals', count(*),
                   count(*) FILTER (WHERE status = 'active')
            FROM goals
            UNION ALL
            SELECT 'kpis', count(*),
                   count(*) FILTER (WHERE is_active = true)
            FROM kpis
            UNION ALL
            SELECT 'reviews', count(*),
                   count(*) FILTER (WHERE status = 'completed')
            FROM performance_reviews
            UNION ALL
            SELECT 'courses', count(*),
                   count(*) FILTER (WHERE is_published = true)
            FROM courses
            UNION ALL
            SELECT 'recognitions', count(*),
                   count(*) FILTER (WHERE status = 'pending')
            FROM recognitions
            UNION ALL
            SELECT 'trainings', count(*), 0 FROM trainings
            UNION ALL
            SELECT 'competencies', count(*), 0 FROM competencies
            UNION ALL
            SELECT 'succession', count(*), 0 FROM succession_positions
        ");

        $map = collect($counts)->keyBy('tbl');
        $reviewRow = $map->get('reviews');
        $recRow = $map->get('recognitions');

        // Get pending reviews and approved recognitions in one more query
        $extra = DB::select("
            SELECT
                (SELECT count(*) FROM performance_reviews WHERE status = 'pending') AS pending_reviews,
                (SELECT count(*) FROM goals WHERE status = 'completed') AS completed_goals,
                (SELECT count(*) FROM recognitions WHERE status = 'approved') AS approved_recognitions
        ");
        $extraRow = $extra[0];

        return [
            'employees' => $map->get('employees')->total,
            'active_employees' => $map->get('employees')->active,
            'goals' => $map->get('goals')->total,
            'active_goals' => $map->get('goals')->active,
            'completed_goals' => $extraRow->completed_goals,
            'kpis' => $map->get('kpis')->total,
            'active_kpis' => $map->get('kpis')->active,
            'performance_reviews' => $map->get('reviews')->total,
            'completed_reviews' => $map->get('reviews')->active,
            'pending_reviews' => $extraRow->pending_reviews,
            'courses' => $map->get('courses')->total,
            'published_courses' => $map->get('courses')->active,
            'trainings' => $map->get('trainings')->total,
            'recognitions' => $map->get('recognitions')->total,
            'pending_recognitions' => $map->get('recognitions')->active,
            'approved_recognitions' => $extraRow->approved_recognitions,
            'competencies' => $map->get('competencies')->total,
            'succession_positions' => $map->get('succession')->total,
        ];
    }

    private function getBreakdowns(): array
    {
        // Combine 3 status count queries into 1 round trip
        $breakdownRows = DB::select("
            SELECT 'goal' AS tbl, status, count(*) AS cnt FROM goals GROUP BY status
            UNION ALL
            SELECT 'review', status, count(*) FROM performance_reviews GROUP BY status
            UNION ALL
            SELECT 'recognition', status, count(*) FROM recognitions GROUP BY status
        ");

        $goals = [];
        $reviews = [];
        $recognitions = [];
        foreach ($breakdownRows as $row) {
            match ($row->tbl) {
                'goal' => $goals[$row->status] = (int) $row->cnt,
                'review' => $reviews[$row->status] = (int) $row->cnt,
                'recognition' => $recognitions[$row->status] = (int) $row->cnt,
            };
        }

        return [
            'goals' => $goals,
            'performance_reviews' => $reviews,
            'recognitions' => $recognitions,
        ];
    }

    private function getAveragePerformanceScore(): float
    {
        return PerformanceReview::whereNotNull('overall_score')->avg('overall_score') ?? 0;
    }

    private function getRecentActivities(): array
    {
        // Combine 5 recent-activity queries into 1 round trip using UNION ALL
        $rows = DB::select("
            SELECT 'goal' AS type, g.id, g.title AS description, g.status, g.created_at,
                   u.name AS employee_name
            FROM goals g
            LEFT JOIN employees e ON g.employee_id = e.id
            LEFT JOIN users u ON e.user_id = u.id
            ORDER BY g.created_at DESC
            LIMIT 5
            UNION ALL
            SELECT 'review', pr.id, 'Performance review submitted', pr.status, pr.created_at,
                   u.name
            FROM performance_reviews pr
            LEFT JOIN employees e ON pr.employee_id = e.id
            LEFT JOIN users u ON e.user_id = u.id
            ORDER BY pr.created_at DESC
            LIMIT 5
            UNION ALL
            SELECT 'recognition', r.id, r.title, r.status, r.created_at,
                   u_to.name
            FROM recognitions r
            LEFT JOIN employees e_to ON r.to_employee_id = e_to.id
            LEFT JOIN users u_to ON e_to.user_id = u_to.id
            ORDER BY r.created_at DESC
            LIMIT 5
            UNION ALL
            SELECT 'course', c.id, c.title,
                   CASE WHEN c.is_published THEN 'published' ELSE 'draft' END,
                   c.created_at, c.creator_id::text
            FROM courses c
            ORDER BY c.created_at DESC
            LIMIT 3
            UNION ALL
            SELECT 'training', t.id, t.title, 'scheduled', t.created_at, t.trainer
            FROM trainings t
            ORDER BY t.created_at DESC
            LIMIT 3
        ");

        $activities = [];
        foreach ($rows as $row) {
            $activities[] = [
                'id' => $row->type.':'.$row->id,
                'type' => $row->type,
                'title' => match ($row->type) {
                    'goal' => 'New goal created',
                    'review' => 'Performance review',
                    'recognition' => 'Recognition given',
                    'course' => 'Course '.($row->status === 'published' ? 'published' : 'drafted'),
                    'training' => 'Training scheduled',
                },
                'description' => $row->description,
                'employee' => $row->employee_name ?? 'System',
                'status' => $row->status,
                'status_color' => $this->statusColor($row->status),
                'created_at' => $row->created_at,
            ];
        }

        // Sort by created_at desc and take 10
        usort($activities, fn ($a, $b) => strcmp($b['created_at'] ?? '', $a['created_at'] ?? ''));

        return array_slice($activities, 0, 10);
    }

    private function statusCounts(string $model, string $column): array
    {
        return DB::table((new $model)->getTable())
            ->selectRaw("{$column} as status, count(*) as count")
            ->groupBy($column)
            ->get()
            ->mapWithKeys(fn ($row) => [$row->status => (int) $row->count])
            ->toArray();
    }

    private function statusColor(string $status): string
    {
        return match ($status) {
            'active', 'completed', 'approved', 'published' => 'emerald',
            'pending', 'draft', 'scheduled' => 'amber',
            'self_review', 'manager_review', 'in_progress' => 'blue',
            'cancelled', 'rejected', 'terminated' => 'red',
            default => 'slate',
        };
    }
}
