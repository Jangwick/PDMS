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
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function dashboard(Request $request)
    {
        $counts = $this->getCounts();
        $breakdowns = $this->getBreakdowns();
        $avgScore = $this->getAveragePerformanceScore();
        $recentActivities = $this->getRecentActivities();

        return response()->json([
            'counts' => $counts,
            'breakdowns' => $breakdowns,
            'avg_performance_score' => round((float) $avgScore, 2),
            'recent_activities' => $recentActivities,
        ]);
    }

    public function charts(Request $request)
    {
        return response()->json([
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
        ]);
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
        $published = Course::where('is_published', true)->count();
        $draft = Course::where('is_published', false)->count();

        return [
            ['name' => 'Published', 'value' => $published],
            ['name' => 'Draft', 'value' => $draft],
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
        $buckets = [
            ['name' => '1-2 (Poor)', 'min' => 1, 'max' => 2],
            ['name' => '2-3 (Fair)', 'min' => 2, 'max' => 3],
            ['name' => '3-4 (Good)', 'min' => 3, 'max' => 4],
            ['name' => '4-5 (Excellent)', 'min' => 4, 'max' => 5],
        ];

        return collect($buckets)->map(function ($bucket) {
            $count = PerformanceReview::whereNotNull('overall_score')
                ->where('overall_score', '>=', $bucket['min'])
                ->where('overall_score', '<', $bucket['max'])
                ->count();

            return ['name' => $bucket['name'], 'value' => $count];
        })->toArray();
    }

    private function getCounts(): array
    {
        return [
            'employees' => Employee::count(),
            'active_employees' => Employee::where('status', 'active')->count(),
            'goals' => Goal::count(),
            'active_goals' => Goal::where('status', 'active')->count(),
            'completed_goals' => Goal::where('status', 'completed')->count(),
            'kpis' => Kpi::count(),
            'active_kpis' => Kpi::where('is_active', true)->count(),
            'performance_reviews' => PerformanceReview::count(),
            'completed_reviews' => PerformanceReview::where('status', 'completed')->count(),
            'pending_reviews' => PerformanceReview::where('status', 'pending')->count(),
            'courses' => Course::count(),
            'published_courses' => Course::where('is_published', true)->count(),
            'trainings' => Training::count(),
            'recognitions' => Recognition::count(),
            'pending_recognitions' => Recognition::where('status', 'pending')->count(),
            'approved_recognitions' => Recognition::where('status', 'approved')->count(),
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
