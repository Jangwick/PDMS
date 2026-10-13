<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AppliesArchivedFilter;
use App\Models\Badge;
use App\Models\Employee;
use App\Models\Recognition;
use App\Models\RecognitionCategory;
use Illuminate\Http\Request;

class CombinedController extends Controller
{
    use AppliesArchivedFilter;

    /**
     * Returns all data needed by the Social Recognition page
     * in a single request. The primary resource (recognitions)
     * is paginated; lookup tables (badges, categories, employees)
     * are returned without pagination since they are small.
     */
    public function recognitionData(Request $request)
    {
        // Returns every employee's records in one payload, so it is for Admins only.
        $this->requireManagerOrHigher($request);

        $perPage = (int) $request->input('per_page', 20);
        $page = (int) $request->input('page', 1);

        $recognitions = Recognition::with(['fromEmployee.user', 'toEmployee.user', 'category', 'badge', 'approver'])
            ->whereHas('fromEmployee')->whereHas('toEmployee');
        $recognitions = $this->applyArchivedFilter($recognitions, $request)
            ->paginate($perPage, ['*'], 'page', $page);

        // Lookup tables — return all records (small tables)
        $badges = Badge::with('recognitions')->get();
        $categories = RecognitionCategory::withCount('recognitions')->get();
        $employees = Employee::with(['user', 'department', 'jobPosition'])->get();

        return response()->json([
            'recognitions' => $recognitions,
            'badges' => $badges,
            'categories' => $categories,
            'employees' => $employees,
        ]);
    }

    /**
     * Returns all data needed by the Competency Management page.
     * Competencies and profiles are paginated; categories and
     * employees are returned without pagination.
     */
    public function competencyData(Request $request)
    {
        // Returns every employee's records in one payload, so it is for Admins only.
        $this->requireManagerOrHigher($request);

        $perPage = (int) $request->input('per_page', 20);
        $page = (int) $request->input('page', 1);

        $competencies = $this->applyArchivedFilter(
            \App\Models\Competency::with('category')->whereHas('category'),
            $request
        )->paginate($perPage, ['*'], 'page', $page);

        $profiles = $this->applyArchivedFilter(
            \App\Models\EmployeeCompetency::with(['employee.user', 'competency.category', 'assessor'])
                ->whereHas('employee')->whereHas('competency'),
            $request
        )->paginate($perPage, ['*'], 'profile_page', $page);

        $categories = \App\Models\CompetencyCategory::withCount('competencies')->get();
        $employees = Employee::with(['user', 'department', 'jobPosition'])->get();

        return response()->json([
            'competencies' => $competencies,
            'categories' => $categories,
            'profiles' => $profiles,
            'employees' => $employees,
        ]);
    }

    /**
     * Returns all data needed by the Learning Management page.
     * Courses and enrollments are paginated; employees are
     * returned without pagination.
     */
    public function learningData(Request $request)
    {
        // Returns every employee's records in one payload, so it is for Admins only.
        $this->requireManagerOrHigher($request);

        $perPage = (int) $request->input('per_page', 20);
        $page = (int) $request->input('page', 1);

        $courses = $this->applyArchivedFilter(
            \App\Models\Course::with(['modules.lessons', 'creator']),
            $request
        )->paginate($perPage, ['*'], 'page', $page);

        $enrollments = $this->applyArchivedFilter(
            \App\Models\Enrollment::with(['employee.user', 'course'])
                ->whereHas('course')->whereHas('employee'),
            $request
        )->paginate($perPage, ['*'], 'enrollment_page', $page);

        $employees = Employee::with(['user', 'department', 'jobPosition'])->get();

        return response()->json([
            'courses' => $courses,
            'enrollments' => $enrollments,
            'employees' => $employees,
        ]);
    }

    /**
     * Returns all data needed by the Performance Management page.
     * Reviews and cycles are paginated; employees are returned
     * without pagination.
     */
    public function performanceData(Request $request)
    {
        // Returns every employee's records in one payload, so it is for Admins only.
        $this->requireManagerOrHigher($request);

        $perPage = (int) $request->input('per_page', 20);
        $page = (int) $request->input('page', 1);

        $reviews = $this->applyArchivedFilter(
            \App\Models\PerformanceReview::with(['cycle', 'employee.user', 'manager', 'assessors.assessor', 'feedbacks'])
                ->whereHas('employee')->whereHas('cycle')->whereHas('manager'),
            $request
        )->paginate($perPage, ['*'], 'page', $page);

        $cycles = $this->applyArchivedFilter(
            \App\Models\PerformanceCycle::with('creator'),
            $request
        )->paginate($perPage, ['*'], 'cycle_page', $page);

        $employees = Employee::with(['user', 'department', 'jobPosition'])->get();

        return response()->json([
            'reviews' => $reviews,
            'cycles' => $cycles,
            'employees' => $employees,
        ]);
    }
}
