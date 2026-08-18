<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Employee;
use App\Models\Goal;
use App\Models\PerformanceReview;
use App\Models\Recognition;
use App\Models\Training;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function dashboard(Request $request)
    {
        $employeesCount = Employee::count();
        $goalsCount = Goal::count();
        $coursesCount = Course::count();
        $trainingsCount = Training::count();
        $recognitionsCount = Recognition::count();

        $avgScore = PerformanceReview::whereNotNull('overall_score')->avg('overall_score') ?? 0;

        $recentActivities = collect()
            ->merge(Goal::latest()->take(5)->get()->map(fn ($g) => [
                'type' => 'goal',
                'description' => $g->title,
                'created_at' => $g->created_at,
            ]))
            ->merge(PerformanceReview::latest()->take(5)->get()->map(fn ($r) => [
                'type' => 'performance_review',
                'description' => 'Performance review for employee #'.$r->employee_id,
                'created_at' => $r->created_at,
            ]))
            ->merge(Recognition::latest()->take(5)->get()->map(fn ($r) => [
                'type' => 'recognition',
                'description' => $r->message,
                'created_at' => $r->created_at,
            ]))
            ->sortByDesc('created_at')
            ->take(10)
            ->values();

        return response()->json([
            'counts' => [
                'employees' => $employeesCount,
                'goals' => $goalsCount,
                'courses' => $coursesCount,
                'trainings' => $trainingsCount,
                'recognitions' => $recognitionsCount,
            ],
            'avg_performance_score' => round((float) $avgScore, 2),
            'recent_activities' => $recentActivities,
        ]);
    }
}
