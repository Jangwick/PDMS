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
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    // Every DB::table() query here carries ->whereNull('…archived_at'):
    // raw queries bypass the Archivable global scope, so exclusions are explicit.
    public function dashboard(Request $request)
    {
        $departmentId = $request->filled('department_id') ? (int) $request->input('department_id') : null;
        $dateFrom = $request->filled('date_from') ? $request->input('date_from') : null;
        $dateTo = $request->filled('date_to') ? $request->input('date_to') : null;

        // An employee's dashboard is their own story: counts, breakdowns and
        // score are scoped to their record, not the organization's.
        $employeeOnly = ! $request->user()?->hasAnyRole(['Admin', 'Trainer']);
        $employeeId = $employeeOnly ? $request->user()->employee?->id : null;

        $self = $employeeId ? $this->employeeStats($employeeId) : null;
        $counts = $self['counts'] ?? $this->getCounts($departmentId, $dateFrom, $dateTo);
        $breakdowns = $self['breakdowns'] ?? $this->getBreakdowns($departmentId, $dateFrom, $dateTo);
        $avgScore = $self['avg'] ?? $this->getAveragePerformanceScore($departmentId, $dateFrom, $dateTo);
        $recentActivities = $this->getRecentActivities($departmentId, $dateFrom, $dateTo, 10, $employeeId);

        return response()->json([
            'counts' => $counts,
            'breakdowns' => $breakdowns,
            'avg_performance_score' => round((float) $avgScore, 2),
            'recent_activities' => $recentActivities,
            'positions_vacancies' => $this->positionsVacancies($departmentId),
            'filters' => [
                'department_id' => $departmentId,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
        ]);
    }

    public function charts(Request $request)
    {
        $departmentId = $request->filled('department_id') ? (int) $request->input('department_id') : null;
        $dateFrom = $request->filled('date_from') ? $request->input('date_from') : null;
        $dateTo = $request->filled('date_to') ? $request->input('date_to') : null;

        $statusRows = $this->statusBreakdown($departmentId, $dateFrom, $dateTo);
        $goalsByStatus = $reviewsByStatus = $recsByStatus = $trainingByStatus = [];
        foreach ($statusRows as $row) {
            match ($row->tbl) {
                'goal' => $goalsByStatus[$row->status] = (int) $row->cnt,
                'review' => $reviewsByStatus[$row->status] = (int) $row->cnt,
                'recognition' => $recsByStatus[$row->status] = (int) $row->cnt,
                'training_session' => $trainingByStatus[$row->status] = (int) $row->cnt,
            };
        }

        $empByDept = $this->employeesByDepartment($departmentId, $dateFrom, $dateTo);
        $recsByCat = $this->recognitionsByCategory($departmentId, $dateFrom, $dateTo);
        $agg = $this->aggregateStats($departmentId, $dateFrom, $dateTo);

        return response()->json([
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
            'succession_readiness' => $this->successionReadiness($departmentId),
            'enrollment_stats' => $this->enrollmentStats($dateFrom, $dateTo),
            'performance_distribution' => $this->performanceDistribution($departmentId, $dateFrom, $dateTo),
            'positions_vacancies' => $this->positionsVacancies($departmentId),
            'filters' => [
                'department_id' => $departmentId,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
        ]);
    }

    private function statusBreakdown(?int $departmentId, ?string $dateFrom, ?string $dateTo): array
    {
        $statusQuery = function (string $table, string $alias, string $employeeColumn = null) use ($departmentId, $dateFrom, $dateTo) {
            $query = DB::table("{$table} as {$alias}")
                ->selectRaw("? AS tbl, {$alias}.status, count(*) AS cnt", [$alias])
                ->whereNull("{$alias}.archived_at")
                ->groupBy("{$alias}.status");

            if ($departmentId && $employeeColumn) {
                $query->join('employees as e', "{$alias}.{$employeeColumn}", '=', 'e.id')
                    ->where('e.department_id', $departmentId)
                    ->whereNull('e.archived_at');
            }

            if ($dateFrom && $dateTo) {
                $query->whereBetween("{$alias}.created_at", [$dateFrom, $dateTo]);
            } elseif ($dateFrom) {
                $query->where("{$alias}.created_at", '>=', $dateFrom);
            } elseif ($dateTo) {
                $query->where("{$alias}.created_at", '<=', $dateTo);
            }

            return $query->get()->map(fn ($row) => (object) ['tbl' => $row->tbl, 'status' => $row->status, 'cnt' => (int) $row->cnt]);
        };

        return array_merge(
            $statusQuery('goals', 'goal', 'employee_id')->toArray(),
            $statusQuery('performance_reviews', 'review', 'employee_id')->toArray(),
            $statusQuery('recognitions', 'recognition', 'to_employee_id')->toArray(),
            $statusQuery('training_sessions', 'training_session')->toArray(),
        );
    }

    private function employeesByDepartment(?int $departmentId, ?string $dateFrom, ?string $dateTo): array
    {
        $query = DB::table('employees')
            ->join('departments', 'employees.department_id', '=', 'departments.id')
            ->select('departments.name as department', DB::raw('count(*) as count'))
            ->where('employees.status', 'active')
            ->whereNull('employees.archived_at')
            ->when($departmentId, fn (Builder $q) => $q->where('employees.department_id', $departmentId))
            ->when($dateFrom && $dateTo, fn (Builder $q) => $q->whereBetween('employees.created_at', [$dateFrom, $dateTo]))
            ->when($dateFrom && !$dateTo, fn (Builder $q) => $q->where('employees.created_at', '>=', $dateFrom))
            ->when(!$dateFrom && $dateTo, fn (Builder $q) => $q->where('employees.created_at', '<=', $dateTo))
            ->groupBy('departments.id', 'departments.name')
            ->orderByDesc('count');

        return $query->get()->map(fn ($row) => ['name' => $row->department, 'value' => (int) $row->count])->toArray();
    }

    private function recognitionsByCategory(?int $departmentId, ?string $dateFrom, ?string $dateTo): array
    {
        $query = DB::table('recognitions')
            ->join('recognition_categories', 'recognitions.recognition_category_id', '=', 'recognition_categories.id')
            ->join('employees', 'recognitions.to_employee_id', '=', 'employees.id')
            ->select('recognition_categories.name as category', DB::raw('count(*) as count'))
            ->whereNull('recognitions.archived_at')
            ->whereNull('employees.archived_at')
            ->when($departmentId, fn (Builder $q) => $q->where('employees.department_id', $departmentId))
            ->when($dateFrom && $dateTo, fn (Builder $q) => $q->whereBetween('recognitions.created_at', [$dateFrom, $dateTo]))
            ->when($dateFrom && !$dateTo, fn (Builder $q) => $q->where('recognitions.created_at', '>=', $dateFrom))
            ->when(!$dateFrom && $dateTo, fn (Builder $q) => $q->where('recognitions.created_at', '<=', $dateTo))
            ->groupBy('recognition_categories.id', 'recognition_categories.name')
            ->orderByDesc('count');

        return $query->get()->map(fn ($row) => ['name' => $row->category, 'value' => (int) $row->count])->toArray();
    }

    private function aggregateStats(?int $departmentId, ?string $dateFrom, ?string $dateTo): object
    {
        $courseQuery = DB::table('courses')
            ->whereNull('archived_at')
            ->selectRaw('count(*) filter (where is_published = ?) as published, count(*) filter (where is_published = ?) as draft', [true, false])
            ->when($dateFrom && $dateTo, fn (Builder $q) => $q->whereBetween('created_at', [$dateFrom, $dateTo]))
            ->when($dateFrom && !$dateTo, fn (Builder $q) => $q->where('created_at', '>=', $dateFrom))
            ->when(!$dateFrom && $dateTo, fn (Builder $q) => $q->where('created_at', '<=', $dateTo));

        $successionQuery = DB::table('successor_pools')
            ->whereNull('successor_pools.archived_at')
            ->selectRaw("count(*) filter (where readiness_level = 'ready') as ready_now, count(*) filter (where readiness_level = 'high_potential') as ready_1_2, count(*) filter (where readiness_level = 'not_ready') as ready_3_5")
            ->when($departmentId, fn (Builder $q) => $q->join('employees', 'successor_pools.employee_id', '=', 'employees.id')->where('employees.department_id', $departmentId)->whereNull('employees.archived_at'))
            ->when($dateFrom && $dateTo, fn (Builder $q) => $q->whereBetween('successor_pools.created_at', [$dateFrom, $dateTo]))
            ->when($dateFrom && !$dateTo, fn (Builder $q) => $q->where('successor_pools.created_at', '>=', $dateFrom))
            ->when(!$dateFrom && $dateTo, fn (Builder $q) => $q->where('successor_pools.created_at', '<=', $dateTo));

        $enrollmentQuery = DB::table('enrollments')
            ->whereNull('archived_at')
            ->selectRaw("count(*) filter (where status = 'in_progress') as enr_in_progress, count(*) filter (where status = 'completed') as enr_completed, count(*) filter (where status = 'enrolled') as enr_not_started")
            ->when($dateFrom && $dateTo, fn (Builder $q) => $q->whereBetween('created_at', [$dateFrom, $dateTo]))
            ->when($dateFrom && !$dateTo, fn (Builder $q) => $q->where('created_at', '>=', $dateFrom))
            ->when(!$dateFrom && $dateTo, fn (Builder $q) => $q->where('created_at', '<=', $dateTo));

        $perfQuery = DB::table('performance_reviews')
            ->whereNull('performance_reviews.archived_at')
            ->whereNotNull('overall_score')
            ->selectRaw("
                count(*) filter (where overall_score >= 0 and overall_score < 25) as bucket_1,
                count(*) filter (where overall_score >= 25 and overall_score < 50) as bucket_2,
                count(*) filter (where overall_score >= 50 and overall_score < 75) as bucket_3,
                count(*) filter (where overall_score >= 75 and overall_score <= 100) as bucket_4
            ")
            ->when($departmentId, fn (Builder $q) => $q->join('employees', 'performance_reviews.employee_id', '=', 'employees.id')->where('employees.department_id', $departmentId)->whereNull('employees.archived_at'))
            ->when($dateFrom && $dateTo, fn (Builder $q) => $q->whereBetween('performance_reviews.created_at', [$dateFrom, $dateTo]))
            ->when($dateFrom && !$dateTo, fn (Builder $q) => $q->where('performance_reviews.created_at', '>=', $dateFrom))
            ->when(!$dateFrom && $dateTo, fn (Builder $q) => $q->where('performance_reviews.created_at', '<=', $dateTo));

        return (object) [
            'published' => $courseQuery->first()->published,
            'draft' => $courseQuery->first()->draft,
            'ready_now' => $successionQuery->first()->ready_now,
            'ready_1_2' => $successionQuery->first()->ready_1_2,
            'ready_3_5' => $successionQuery->first()->ready_3_5,
            'enr_in_progress' => $enrollmentQuery->first()->enr_in_progress,
            'enr_completed' => $enrollmentQuery->first()->enr_completed,
            'enr_not_started' => $enrollmentQuery->first()->enr_not_started,
            'bucket_1' => $perfQuery->first()->bucket_1,
            'bucket_2' => $perfQuery->first()->bucket_2,
            'bucket_3' => $perfQuery->first()->bucket_3,
            'bucket_4' => $perfQuery->first()->bucket_4,
        ];
    }

    /**
     * Panel item 8: headcount against open seats per position, for the
     * "Positions and vacancies" chart. Rows sorted so the positions with
     * openings lead.
     */
    private function positionsVacancies(?int $departmentId): array
    {
        return DB::table('job_positions')
            ->select('title', 'headcount', 'vacancies')
            ->whereNull('archived_at')
            ->when($departmentId, fn (Builder $q) => $q->where('department_id', $departmentId))
            ->where(fn (Builder $q) => $q->where('headcount', '>', 0)->orWhere('vacancies', '>', 0))
            ->orderByDesc('vacancies')
            ->orderBy('title')
            ->get()
            ->map(fn ($row) => [
                'label' => $row->title,
                'headcount' => (int) $row->headcount,
                'vacancies' => (int) $row->vacancies,
            ])
            ->toArray();
    }

    private function successionReadiness(?int $departmentId): array
    {
        $query = DB::table('successor_pools')
            ->select('readiness_level', DB::raw('count(*) as count'))
            ->whereNull('successor_pools.archived_at')
            ->when($departmentId, fn (Builder $q) => $q->join('employees', 'successor_pools.employee_id', '=', 'employees.id')->where('employees.department_id', $departmentId)->whereNull('employees.archived_at'))
            ->groupBy('readiness_level');

        return $query->get()->map(fn ($row) => [
            'name' => ucfirst(str_replace('_', ' ', $row->readiness_level)),
            'value' => (int) $row->count,
        ])->toArray();
    }

    private function enrollmentStats(?string $dateFrom, ?string $dateTo): array
    {
        $query = DB::table('enrollments')
            ->select('status', DB::raw('count(*) as count'))
            ->whereNull('archived_at')
            ->when($dateFrom && $dateTo, fn (Builder $q) => $q->whereBetween('created_at', [$dateFrom, $dateTo]))
            ->when($dateFrom && !$dateTo, fn (Builder $q) => $q->where('created_at', '>=', $dateFrom))
            ->when(!$dateFrom && $dateTo, fn (Builder $q) => $q->where('created_at', '<=', $dateTo))
            ->groupBy('status');

        $counts = $query->get()->mapWithKeys(fn ($row) => [$row->status => (int) $row->count])->toArray();

        $statuses = [
            'enrolled' => 'Enrolled',
            'in_progress' => 'In progress',
            'completed' => 'Completed',
            'dropped' => 'Dropped',
        ];

        return collect($statuses)
            ->map(fn ($label, $status) => ['status' => $status, 'name' => $label, 'value' => $counts[$status] ?? 0])
            ->values()
            ->toArray();
    }

    private function performanceDistribution(?int $departmentId, ?string $dateFrom, ?string $dateTo): array
    {
        $stats = DB::table('performance_reviews')
            ->whereNull('performance_reviews.archived_at')
            ->whereNotNull('overall_score')
            ->selectRaw("
                count(*) filter (where overall_score >= 0 and overall_score < 25) as bucket_1,
                count(*) filter (where overall_score >= 25 and overall_score < 50) as bucket_2,
                count(*) filter (where overall_score >= 50 and overall_score < 75) as bucket_3,
                count(*) filter (where overall_score >= 75 and overall_score <= 100) as bucket_4
            ")
            ->when($departmentId, fn (Builder $q) => $q->join('employees', 'performance_reviews.employee_id', '=', 'employees.id')->where('employees.department_id', $departmentId)->whereNull('employees.archived_at'))
            ->when($dateFrom && $dateTo, fn (Builder $q) => $q->whereBetween('performance_reviews.created_at', [$dateFrom, $dateTo]))
            ->when($dateFrom && !$dateTo, fn (Builder $q) => $q->where('performance_reviews.created_at', '>=', $dateFrom))
            ->when(!$dateFrom && $dateTo, fn (Builder $q) => $q->where('performance_reviews.created_at', '<=', $dateTo))
            ->first();

        return [
            ['name' => '0-25 (Needs improvement)', 'value' => (int) $stats->bucket_1],
            ['name' => '25-50 (Below average)', 'value' => (int) $stats->bucket_2],
            ['name' => '50-75 (Good)', 'value' => (int) $stats->bucket_3],
            ['name' => '75-100 (Excellent)', 'value' => (int) $stats->bucket_4],
        ];
    }

    /**
     * One employee's snapshot: their goals (owned or assigned), reviews,
     * recognitions received, enrollments and attended sessions. Same response
     * shape as the org payload so the frontend only swaps labels.
     */
    private function employeeStats(int $employeeId): array
    {
        $goalStatuses = Goal::query()
            ->where(fn ($q) => $q->where('employee_id', $employeeId)
                ->orWhereExists(fn ($sub) => $sub->selectRaw('1')
                    ->from('goal_assignees')
                    ->whereColumn('goal_assignees.goal_id', 'goals.id')
                    ->where('employee_id', $employeeId)))
            ->groupBy('status')
            ->selectRaw('status, count(*) as cnt')
            ->pluck('cnt', 'status')
            ->map(fn ($cnt) => (int) $cnt)->all();

        $reviewStatuses = PerformanceReview::where('employee_id', $employeeId)
            ->groupBy('status')
            ->selectRaw('status, count(*) as cnt')
            ->pluck('cnt', 'status')
            ->map(fn ($cnt) => (int) $cnt)->all();

        $recognitionStatuses = Recognition::where('to_employee_id', $employeeId)
            ->groupBy('status')
            ->selectRaw('status, count(*) as cnt')
            ->pluck('cnt', 'status')
            ->map(fn ($cnt) => (int) $cnt)->all();

        $enrollments = DB::table('enrollments')->where('employee_id', $employeeId)
            ->selectRaw('count(*) as total, count(*) filter (where certificate_granted_at is not null) as certificates')
            ->first();

        $sessionsAttended = DB::table('attendance')
            ->where('employee_id', $employeeId)
            ->whereIn('status', ['present', 'late'])
            ->count();

        $avg = PerformanceReview::where('employee_id', $employeeId)
            ->whereNotNull('overall_score')
            ->avg('overall_score') ?? 0;

        return [
            'counts' => [
                'active_goals' => $goalStatuses['active'] ?? 0,
                'goals' => array_sum($goalStatuses),
                'completed_goals' => $goalStatuses['completed'] ?? 0,
                'performance_reviews' => array_sum($reviewStatuses),
                'completed_reviews' => $reviewStatuses['completed'] ?? 0,
                'pending_reviews' => ($reviewStatuses['pending'] ?? 0) + ($reviewStatuses['self_review'] ?? 0) + ($reviewStatuses['manager_review'] ?? 0),
                'enrollments' => (int) ($enrollments->total ?? 0),
                'certificates' => (int) ($enrollments->certificates ?? 0),
                'sessions_attended' => $sessionsAttended,
                'recognitions' => array_sum($recognitionStatuses),
                'approved_recognitions' => $recognitionStatuses['approved'] ?? 0,
            ],
            'breakdowns' => [
                'goals' => $goalStatuses,
                'performance_reviews' => $reviewStatuses,
                'recognitions' => $recognitionStatuses,
            ],
            'avg' => $avg,
        ];
    }

    private function getCounts(?int $departmentId, ?string $dateFrom, ?string $dateTo): array
    {
        $dateWhere = function (Builder $q, $col = 'created_at') use ($dateFrom, $dateTo) {
            $q->when($dateFrom && $dateTo, fn (Builder $inner) => $inner->whereBetween($col, [$dateFrom, $dateTo]))
                ->when($dateFrom && !$dateTo, fn (Builder $inner) => $inner->where($col, '>=', $dateFrom))
                ->when(!$dateFrom && $dateTo, fn (Builder $inner) => $inner->where($col, '<=', $dateTo));
        };

        $employees = DB::table('employees')->whereNull('employees.archived_at')->when($departmentId, fn (Builder $q) => $q->where('department_id', $departmentId));
        $goals = DB::table('goals')->whereNull('goals.archived_at')->when($departmentId, fn (Builder $q) => $q->join('employees', 'goals.employee_id', '=', 'employees.id')->where('employees.department_id', $departmentId)->whereNull('employees.archived_at'));
        $reviews = DB::table('performance_reviews')->whereNull('performance_reviews.archived_at')->when($departmentId, fn (Builder $q) => $q->join('employees', 'performance_reviews.employee_id', '=', 'employees.id')->where('employees.department_id', $departmentId)->whereNull('employees.archived_at'));
        $recognitions = DB::table('recognitions')->whereNull('recognitions.archived_at')->when($departmentId, fn (Builder $q) => $q->join('employees', 'recognitions.to_employee_id', '=', 'employees.id')->where('employees.department_id', $departmentId)->whereNull('employees.archived_at'));

        $dateWhere($employees);
        $dateWhere($goals);
        $dateWhere($reviews);
        $dateWhere($recognitions);

        $courses = DB::table('courses')->whereNull('archived_at')->tap(fn (Builder $q) => $dateWhere($q));
        $trainings = DB::table('trainings')->whereNull('archived_at')->tap(fn (Builder $q) => $dateWhere($q));
        $kpis = DB::table('kpis')->whereNull('archived_at')->tap(fn (Builder $q) => $dateWhere($q));
        $competencies = DB::table('competencies')->whereNull('archived_at')->tap(fn (Builder $q) => $dateWhere($q));
        $succession = DB::table('succession_positions')->whereNull('archived_at')->tap(fn (Builder $q) => $dateWhere($q));
        $vacantPositions = DB::table('job_positions')->whereNull('archived_at')->when($departmentId, fn (Builder $q) => $q->where('department_id', $departmentId))->where('vacancies', '>', 0);

        return [
            'employees' => (clone $employees)->count(),
            'active_employees' => (clone $employees)->where('employees.status', 'active')->count(),
            'goals' => (clone $goals)->count(),
            'active_goals' => (clone $goals)->where('goals.status', 'active')->count(),
            'completed_goals' => (clone $goals)->where('goals.status', 'completed')->count(),
            'kpis' => (clone $kpis)->count(),
            'active_kpis' => (clone $kpis)->where('is_active', true)->count(),
            'performance_reviews' => (clone $reviews)->count(),
            'completed_reviews' => (clone $reviews)->where('performance_reviews.status', 'completed')->count(),
            'pending_reviews' => (clone $reviews)->where('performance_reviews.status', 'pending')->count(),
            'courses' => (clone $courses)->count(),
            'published_courses' => (clone $courses)->where('is_published', true)->count(),
            'trainings' => (clone $trainings)->count(),
            'recognitions' => (clone $recognitions)->count(),
            'pending_recognitions' => (clone $recognitions)->where('recognitions.status', 'pending')->count(),
            'approved_recognitions' => (clone $recognitions)->where('recognitions.status', 'approved')->count(),
            'competencies' => (clone $competencies)->count(),
            'succession_positions' => (clone $succession)->count(),
            'vacant_positions' => (clone $vacantPositions)->count(),
            'open_vacancies' => (int) (clone $vacantPositions)->sum('vacancies'),
        ];
    }

    private function getBreakdowns(?int $departmentId, ?string $dateFrom, ?string $dateTo): array
    {
        $goals = $this->statusCountsFiltered(Goal::class, 'status', $departmentId, $dateFrom, $dateTo, 'employee_id');
        $reviews = $this->statusCountsFiltered(PerformanceReview::class, 'status', $departmentId, $dateFrom, $dateTo, 'employee_id');
        $recognitions = $this->statusCountsFiltered(Recognition::class, 'status', $departmentId, $dateFrom, $dateTo, 'to_employee_id');

        return [
            'goals' => $goals,
            'performance_reviews' => $reviews,
            'recognitions' => $recognitions,
        ];
    }

    private function statusCountsFiltered(string $model, string $column, ?int $departmentId, ?string $dateFrom, ?string $dateTo, string $employeeColumn): array
    {
        $table = (new $model)->getTable();
        $query = DB::table($table)
            ->selectRaw("{$table}.{$column} as status, count(*) as count")
            ->whereNull("{$table}.archived_at")
            ->when($departmentId, function (Builder $q) use ($table, $employeeColumn, $departmentId) {
                $q->join('employees', "{$table}.{$employeeColumn}", '=', 'employees.id')
                    ->where('employees.department_id', $departmentId)
                    ->whereNull('employees.archived_at');
            })
            ->when($dateFrom && $dateTo, fn (Builder $q) => $q->whereBetween("{$table}.created_at", [$dateFrom, $dateTo]))
            ->when($dateFrom && !$dateTo, fn (Builder $q) => $q->where("{$table}.created_at", '>=', $dateFrom))
            ->when(!$dateFrom && $dateTo, fn (Builder $q) => $q->where("{$table}.created_at", '<=', $dateTo))
            ->groupBy("{$table}.{$column}");

        return $query->get()->mapWithKeys(fn ($row) => [$row->status => (int) $row->count])->toArray();
    }

    private function getAveragePerformanceScore(?int $departmentId, ?string $dateFrom, ?string $dateTo): float
    {
        return PerformanceReview::query()
            ->whereNotNull('overall_score')
            ->when($departmentId, fn ($q) => $q->whereHas('employee', fn ($emp) => $emp->where('department_id', $departmentId)))
            ->when($dateFrom && $dateTo, fn ($q) => $q->whereBetween('created_at', [$dateFrom, $dateTo]))
            ->when($dateFrom && !$dateTo, fn ($q) => $q->where('created_at', '>=', $dateFrom))
            ->when(!$dateFrom && $dateTo, fn ($q) => $q->where('created_at', '<=', $dateTo))
            ->avg('overall_score') ?? 0;
    }

    private function getRecentActivities(?int $departmentId, ?string $dateFrom, ?string $dateTo, int $limit = 10, ?int $employeeId = null): array
    {
        $dateRange = function (Builder $q, string $column) use ($dateFrom, $dateTo) {
            $q->when($dateFrom && $dateTo, fn (Builder $inner) => $inner->whereBetween($column, [$dateFrom, $dateTo]))
                ->when($dateFrom && !$dateTo, fn (Builder $inner) => $inner->where($column, '>=', $dateFrom))
                ->when(!$dateFrom && $dateTo, fn (Builder $inner) => $inner->where($column, '<=', $dateTo));
        };

        $goals = DB::table('goals as g')
            ->selectRaw("'goal' as type, g.id, g.title as description, g.status, g.created_at, u.name as employee_name")
            ->leftJoin('employees as e', 'g.employee_id', '=', 'e.id')
            ->leftJoin('users as u', 'e.user_id', '=', 'u.id')
            ->whereNull('g.archived_at')
            ->whereNull('e.archived_at')
            ->when($departmentId, fn (Builder $q) => $q->where('e.department_id', $departmentId))
            ->when($employeeId, fn (Builder $q) => $q->where(fn (Builder $inner) => $inner->where('g.employee_id', $employeeId)->orWhereExists(function ($sub) use ($employeeId) {
                $sub->selectRaw('1')->from('goal_assignees as ga')->whereColumn('ga.goal_id', 'g.id')->where('ga.employee_id', $employeeId);
            })))
            ->tap(fn (Builder $q) => $dateRange($q, 'g.created_at'))
            ->orderByDesc('g.created_at')
            ->limit(5);

        $reviews = DB::table('performance_reviews as pr')
            ->selectRaw("'review' as type, pr.id, 'Performance review submitted' as description, pr.status, pr.created_at, u.name as employee_name")
            ->leftJoin('employees as e', 'pr.employee_id', '=', 'e.id')
            ->leftJoin('users as u', 'e.user_id', '=', 'u.id')
            ->whereNull('pr.archived_at')
            ->whereNull('e.archived_at')
            ->when($departmentId, fn (Builder $q) => $q->where('e.department_id', $departmentId))
            ->when($employeeId, fn (Builder $q) => $q->where('pr.employee_id', $employeeId))
            ->tap(fn (Builder $q) => $dateRange($q, 'pr.created_at'))
            ->orderByDesc('pr.created_at')
            ->limit(5);

        $recognitions = DB::table('recognitions as r')
            ->selectRaw("'recognition' as type, r.id, r.title as description, r.status, r.created_at, u_to.name as employee_name")
            ->leftJoin('employees as e_to', 'r.to_employee_id', '=', 'e_to.id')
            ->leftJoin('users as u_to', 'e_to.user_id', '=', 'u_to.id')
            ->whereNull('r.archived_at')
            ->whereNull('e_to.archived_at')
            ->when($departmentId, fn (Builder $q) => $q->where('e_to.department_id', $departmentId))
            ->when($employeeId, fn (Builder $q) => $q->where(fn (Builder $inner) => $inner->where('r.to_employee_id', $employeeId)->orWhere('r.from_employee_id', $employeeId)))
            ->tap(fn (Builder $q) => $dateRange($q, 'r.created_at'))
            ->orderByDesc('r.created_at')
            ->limit(5);

        // For an employee these sources become personal: enrolled courses and
        // attended sessions, stamped with the enrollment/attendance date.
        $courses = DB::table('courses as c')
            ->selectRaw("'course' as type, c.id, c.title as description, ".($employeeId ? "en.status" : "CASE WHEN c.is_published THEN 'published' ELSE 'draft' END")." as status, ".($employeeId ? 'en.created_at' : 'c.created_at').", ".($employeeId ? 'u2.name' : "COALESCE(u.name, 'System')")." as employee_name")
            ->leftJoin('users as u', 'c.created_by', '=', 'u.id')
            ->when($employeeId, fn (Builder $q) => $q
                ->join('enrollments as en', 'en.course_id', '=', 'c.id')
                ->where('en.employee_id', $employeeId)
                ->join('employees as ae', 'en.employee_id', '=', 'ae.id')
                ->join('users as u2', 'ae.user_id', '=', 'u2.id'))
            ->whereNull('c.archived_at')
            ->tap(fn (Builder $q) => $dateRange($q, $employeeId ? 'en.created_at' : 'c.created_at'))
            ->orderByDesc($employeeId ? 'en.created_at' : 'c.created_at')
            ->limit(3);

        $trainings = DB::table('trainings as t')
            ->selectRaw("'training' as type, t.id, t.title as description, ".($employeeId ? 'at.status' : "'scheduled'")." as status, ".($employeeId ? 'at.check_in' : 't.created_at').", ".($employeeId ? 'u2.name' : 't.trainer')." as employee_name")
            ->when($employeeId, fn (Builder $q) => $q
                ->join('training_sessions as ts', 'ts.training_id', '=', 't.id')
                ->join('attendance as at', 'at.training_session_id', '=', 'ts.id')
                ->where('at.employee_id', $employeeId)
                ->join('employees as ae', 'at.employee_id', '=', 'ae.id')
                ->join('users as u2', 'ae.user_id', '=', 'u2.id'))
            ->whereNull('t.archived_at')
            ->tap(fn (Builder $q) => $dateRange($q, $employeeId ? 'at.check_in' : 't.created_at'))
            ->orderByDesc($employeeId ? 'at.check_in' : 't.created_at')
            ->limit(3);

        $rows = $goals
            ->unionAll($reviews)
            ->unionAll($recognitions)
            ->unionAll($courses)
            ->unionAll($trainings)
            ->get();

        $activities = [];
        foreach ($rows as $row) {
            $activities[] = [
                'id' => $row->type.':'.$row->id,
                'type' => $row->type,
                'title' => match ($row->type) {
                    'goal' => 'New goal created',
                    'review' => 'Performance review',
                    'recognition' => 'Recognition given',
                    'course' => $employeeId ? 'Course enrolled' : 'Course '.($row->status === 'published' ? 'published' : 'drafted'),
                    'training' => $employeeId ? 'Training attended' : 'Training scheduled',
                },
                'description' => $row->description,
                'employee' => $row->employee_name ?? 'System',
                'status' => $row->status,
                'status_color' => $this->statusColor($row->status),
                'created_at' => $row->created_at,
            ];
        }

        usort($activities, fn ($a, $b) => strcmp($b['created_at'] ?? '', $a['created_at'] ?? ''));

        return array_slice($activities, 0, $limit);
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
