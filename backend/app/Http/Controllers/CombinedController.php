<?php

namespace App\Http\Controllers;

use App\Models\Badge;
use App\Models\Employee;
use App\Models\Recognition;
use App\Models\RecognitionCategory;
use Illuminate\Http\Request;

class CombinedController extends Controller
{
    /**
     * Returns all data needed by the Social Recognition page
     * in a single request, eliminating 4 concurrent calls.
     */
    public function recognitionData(Request $request)
    {
        $perPage = $request->input('per_page', 100);

        $recognitions = Recognition::with(['fromEmployee.user', 'toEmployee.user', 'category', 'badge', 'approver'])
            ->paginate($perPage);

        $badges = Badge::with('recognitions')->paginate($perPage);

        $categories = RecognitionCategory::withCount('recognitions')->paginate(100);

        $employees = Employee::with(['user', 'department', 'jobPosition'])
            ->paginate($perPage);

        return response()->json([
            'recognitions' => $recognitions,
            'badges' => $badges,
            'categories' => $categories,
            'employees' => $employees,
        ]);
    }

    /**
     * Returns all data needed by the Competency Management page
     * in a single request, eliminating 3 concurrent calls.
     */
    public function competencyData(Request $request)
    {
        $perPage = $request->input('per_page', 100);

        $competencies = \App\Models\Competency::with('category')->paginate($perPage);

        $categories = \App\Models\CompetencyCategory::withCount('competencies')->paginate(100);

        $profiles = \App\Models\CompetencyProfile::with(['employee.user', 'competency.category', 'assessor'])
            ->paginate($perPage);

        $employees = Employee::with(['user', 'department', 'jobPosition'])
            ->paginate($perPage);

        return response()->json([
            'competencies' => $competencies,
            'categories' => $categories,
            'profiles' => $profiles,
            'employees' => $employees,
        ]);
    }

    /**
     * Returns all data needed by the Learning Management page
     * in a single request, eliminating 3 concurrent calls.
     */
    public function learningData(Request $request)
    {
        $perPage = $request->input('per_page', 100);

        $courses = \App\Models\Course::with(['modules.lessons', 'creator'])->paginate($perPage);

        $enrollments = \App\Models\Enrollment::with(['employee.user', 'course', 'lesson.module'])
            ->paginate($perPage);

        $employees = Employee::with(['user', 'department', 'jobPosition'])
            ->paginate($perPage);

        return response()->json([
            'courses' => $courses,
            'enrollments' => $enrollments,
            'employees' => $employees,
        ]);
    }

    /**
     * Returns all data needed by the Performance Management page
     * in a single request, eliminating 3 concurrent calls.
     */
    public function performanceData(Request $request)
    {
        $perPage = $request->input('per_page', 100);

        $reviews = \App\Models\PerformanceReview::with(['cycle', 'employee.user', 'manager', 'assessors.assessor', 'feedbacks'])
            ->paginate($perPage);

        $cycles = \App\Models\PerformanceCycle::with('creator')->paginate($perPage);

        $employees = Employee::with(['user', 'department', 'jobPosition'])
            ->paginate($perPage);

        return response()->json([
            'reviews' => $reviews,
            'cycles' => $cycles,
            'employees' => $employees,
        ]);
    }
}
