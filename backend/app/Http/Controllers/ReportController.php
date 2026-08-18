<?php

namespace App\Http\Controllers;

use App\Models\Competency;
use App\Models\Course;
use App\Models\Employee;
use App\Models\Goal;
use App\Models\Kpi;
use App\Models\PerformanceReview;
use App\Models\Recognition;
use App\Models\SuccessionPosition;
use App\Models\Training;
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
