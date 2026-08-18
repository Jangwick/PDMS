<?php

namespace App\Http\Controllers;

use App\Models\Feedback;
use App\Models\PerformanceReview;
use App\Models\ReviewAssessor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PerformanceReviewController extends Controller
{
    public function index(Request $request)
    {
        $query = PerformanceReview::with(['cycle', 'employee.user', 'manager', 'assessors.assessor', 'feedbacks']);

        if ($request->has('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }

        if ($request->has('performance_cycle_id')) {
            $query->where('performance_cycle_id', $request->input('performance_cycle_id'));
        }

        if ($request->has('status')) {
            $query->where('status', $request->input('status'));
        }

        return response()->json($query->paginate(20));
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'performance_cycle_id' => 'required|exists:performance_cycles,id',
            'employee_id' => 'required|exists:employees,id',
            'manager_id' => 'required|exists:users,id',
            'status' => 'nullable|string|in:pending,self_review,manager_review,completed',
            'overall_score' => 'nullable|numeric|min:0|max:100',
            'summary' => 'nullable|string',
        ]);

        $validated['status'] = $validated['status'] ?? 'pending';

        $review = PerformanceReview::create($validated);

        return response()->json($review->load(['cycle', 'employee', 'manager']), 201);
    }

    public function show(PerformanceReview $performanceReview)
    {
        return response()->json($performanceReview->load([
            'cycle',
            'employee',
            'manager',
            'assessors.assessor',
            'feedbacks.fromUser',
            'feedbacks.toUser',
        ]));
    }

    public function update(Request $request, PerformanceReview $performanceReview)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'performance_cycle_id' => 'sometimes|exists:performance_cycles,id',
            'employee_id' => 'sometimes|exists:employees,id',
            'manager_id' => 'sometimes|exists:users,id',
            'status' => 'nullable|string|in:pending,self_review,manager_review,completed',
            'overall_score' => 'nullable|numeric|min:0|max:100',
            'summary' => 'nullable|string',
        ]);

        $performanceReview->update($validated);

        return response()->json($performanceReview->load(['cycle', 'employee', 'manager', 'assessors.assessor', 'feedbacks']));
    }

    public function destroy(Request $request, PerformanceReview $performanceReview)
    {
        $this->requireManagerOrHigher($request);

        $performanceReview->delete();

        return response()->json(['message' => 'Performance review deleted successfully.']);
    }

    public function addAssessor(Request $request, PerformanceReview $performanceReview)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'assessor_id' => 'required|exists:users,id',
            'assessment_type' => 'required|string|in:self,manager,peer,external',
            'score' => 'nullable|numeric|min:0|max:100',
            'comments' => 'nullable|string',
            'completed_at' => 'nullable|date',
        ]);

        $validated['performance_review_id'] = $performanceReview->id;

        $assessor = ReviewAssessor::create($validated);

        return response()->json($assessor->load('assessor'), 201);
    }

    public function submitFeedback(Request $request, PerformanceReview $performanceReview)
    {
        $validated = $request->validate([
            'to_user_id' => 'required|exists:users,id',
            'feedback_type' => 'required|string|in:positive,constructive,general',
            'content' => 'required|string',
            'is_anonymous' => 'nullable|boolean',
        ]);

        $feedback = Feedback::create([
            'performance_review_id' => $performanceReview->id,
            'from_user_id' => Auth::id(),
            'to_user_id' => $validated['to_user_id'],
            'feedback_type' => $validated['feedback_type'],
            'content' => $validated['content'],
            'is_anonymous' => $validated['is_anonymous'] ?? false,
        ]);

        return response()->json($feedback->load(['fromUser', 'toUser']), 201);
    }
}
