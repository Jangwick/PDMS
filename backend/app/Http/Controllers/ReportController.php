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
        $data = Cache::remember('reports.dashboard', 60, function () {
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
        $data = Cache::remember('reports.charts', 60, function () {
            return [
                'employees_by_department' => $this->employeesByDepartment(),
                'goals_by_status' => $this->statusCounts(Goal::class, 'status'),
                'reviews_by_status' => $this->statusCounts(PerformanceReview::class, 'status'),
                'recognitions_by_status' => $this->statusCounts(Recognition::class, 'status'),
                'recognitions_by_category' => $this->recognitionsByCategory(),
                'training_sessions_by_status' => $this->statusCounts(TrainingSession::class, 'status'),
                'courses_by_publication' => $this->coursesByPublication(),
                'succession_readiness' => $this->successionReadiness(),
                'enrollment_stats' => $this->enrollmentStats(),
                'performance_distribution' => $this->performanceDistribution(),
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
        // Use conditional aggregation to reduce 17 queries to 7 (one per table)
        $empStats = DB::table('employees')
            ->selectRaw('count(*) as total, count(*) filter (where status = ?) as active', ['active'])
            ->first();

        $goalStats = DB::table('goals')
            ->selectRaw('count(*) as total, count(*) filter (where status = ?) as active, count(*) filter (where status = ?) as completed', ['active', 'completed'])
            ->first();

        $kpiStats = DB::table('kpis')
            ->selectRaw('count(*) as total, count(*) filter (where is_active = ?) as active', [true])
            ->first();

        $reviewStats = DB::table('performance_reviews')
            ->selectRaw('count(*) as total, count(*) filter (where status = ?) as completed, count(*) filter (where status = ?) as pending', ['completed', 'pending'])
            ->first();

        $courseStats = DB::table('courses')
            ->selectRaw('count(*) as total, count(*) filter (where is_published = ?) as published', [true])
            ->first();

        $recStats = DB::table('recognitions')
            ->selectRaw('count(*) as total, count(*) filter (where status = ?) as pending, count(*) filter (where status = ?) as approved', ['pending', 'approved'])
            ->first();

        return [
            'employees' => $empStats->total,
            'active_employees' => $empStats->active,
            'goals' => $goalStats->total,
            'active_goals' => $goalStats->active,
            'completed_goals' => $goalStats->completed,
            'kpis' => $kpiStats->total,
            'active_kpis' => $kpiStats->active,
            'performance_reviews' => $reviewStats->total,
            'completed_reviews' => $reviewStats->completed,
            'pending_reviews' => $reviewStats->pending,
            'courses' => $courseStats->total,
            'published_courses' => $courseStats->published,
            'trainings' => Training::count(),
            'recognitions' => $recStats->total,
            'pending_recognitions' => $recStats->pending,
            'approved_recognitions' => $recStats->approved,
            'competencies' => Competency::count(),
            'succession_positions' => SuccessionPosition::count(),
        ];
    }

    private function getBreakdowns(): array
    {
        return [
            'goals' => $this->statusCounts(Goal::class, 'status'),
            'performance_reviews' => $this->statusCounts(PerformanceReview::class, 'status'),
            'recognitions' => $this->statusCounts(Recognition::class, 'status'),
        ];
    }

    private function getAveragePerformanceScore(): float
    {
        return PerformanceReview::whereNotNull('overall_score')->avg('overall_score') ?? 0;
    }

    private function getRecentActivities(): array
    {
        return collect([
            ...$this->recentGoals(),
            ...$this->recentReviews(),
            ...$this->recentRecognitions(),
            ...$this->recentCourses(),
            ...$this->recentTrainings(),
        ])
            ->sortByDesc('created_at')
            ->take(10)
            ->values()
            ->toArray();
    }

    private function recentGoals(): array
    {
        return Goal::with(['employee.user'])
            ->latest()
            ->take(5)
            ->get()
            ->map(fn (Goal $goal) => [
                'id' => 'goal:'.$goal->id,
                'type' => 'goal',
                'title' => 'New goal created',
                'description' => $goal->title,
                'employee' => $goal->employee?->user?->name ?? 'Employee #'.$goal->employee_id,
                'status' => $goal->status,
                'status_color' => $this->statusColor($goal->status),
                'created_at' => $goal->created_at?->toISOString(),
            ])
            ->toArray();
    }

    private function recentReviews(): array
    {
        return PerformanceReview::with(['employee.user'])
            ->latest()
            ->take(5)
            ->get()
            ->map(fn (PerformanceReview $review) => [
                'id' => 'review:'.$review->id,
                'type' => 'performance_review',
                'title' => 'Performance review',
                'description' => 'Performance review submitted',
                'employee' => $review->employee?->user?->name ?? 'Employee #'.$review->employee_id,
                'status' => $review->status,
                'status_color' => $this->statusColor($review->status),
                'created_at' => $review->created_at?->toISOString(),
            ])
            ->toArray();
    }

    private function recentRecognitions(): array
    {
        return Recognition::with(['fromEmployee.user', 'toEmployee.user'])
            ->latest()
            ->take(5)
            ->get()
            ->map(fn (Recognition $recognition) => [
                'id' => 'recognition:'.$recognition->id,
                'type' => 'recognition',
                'title' => 'Recognition given',
                'description' => $recognition->title,
                'employee' => $recognition->toEmployee?->user?->name ?? 'Employee #'.$recognition->to_employee_id,
                'from_employee' => $recognition->fromEmployee?->user?->name ?? 'Employee #'.$recognition->from_employee_id,
                'status' => $recognition->status,
                'status_color' => $this->statusColor($recognition->status),
                'created_at' => $recognition->created_at?->toISOString(),
            ])
            ->toArray();
    }

    private function recentCourses(): array
    {
        return Course::with(['creator'])
            ->latest()
            ->take(3)
            ->get()
            ->map(fn (Course $course) => [
                'id' => 'course:'.$course->id,
                'type' => 'course',
                'title' => 'Course '.($course->is_published ? 'published' : 'drafted'),
                'description' => $course->title,
                'employee' => $course->creator?->name ?? 'System',
                'status' => $course->is_published ? 'published' : 'draft',
                'status_color' => $this->statusColor($course->is_published ? 'published' : 'draft'),
                'created_at' => $course->created_at?->toISOString(),
            ])
            ->toArray();
    }

    private function recentTrainings(): array
    {
        return Training::latest()
            ->take(3)
            ->get()
            ->map(fn (Training $training) => [
                'id' => 'training:'.$training->id,
                'type' => 'training',
                'title' => 'Training scheduled',
                'description' => $training->title,
                'employee' => $training->trainer ?? 'HR',
                'status' => 'scheduled',
                'status_color' => 'blue',
                'created_at' => $training->created_at?->toISOString(),
            ])
            ->toArray();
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
