<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Enrollment;
use App\Models\ExamAttempt;
use App\Models\Feedback;
use App\Models\PerformanceReview;
use App\Models\Progress;
use App\Models\Recommendation;
use App\Models\ReviewAssessor;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\ReviewRecommendationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PerformanceReviewController extends Controller
{
    use HandlesArchive;

    protected string $archiveModel = PerformanceReview::class;

    public function index(Request $request)
    {
        $user = $request->user();
        // A review hides while its employee or cycle is archived.
        $baseQuery = $this->applyArchivedFilter(
            $this->visibleQuery($user)->whereHas('employee')->whereHas('cycle'),
            $request
        );

        $listQuery = clone $baseQuery;

        if ($request->filled('employee_id')) {
            $listQuery->where('employee_id', $request->input('employee_id'));
        }

        if ($request->filled('performance_cycle_id')) {
            $listQuery->where('performance_cycle_id', $request->input('performance_cycle_id'));
        }

        if ($request->filled('status')) {
            $listQuery->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $listQuery->where(function (Builder $q) use ($search) {
                $q->whereHas('employee.user', fn (Builder $employee) => $employee->whereRaw('LOWER(name) LIKE ?', [$search]))
                    ->orWhereHas('manager', fn (Builder $manager) => $manager->whereRaw('LOWER(name) LIKE ?', [$search]))
                    ->orWhereHas('cycle', fn (Builder $cycle) => $cycle->whereRaw('LOWER(name) LIKE ?', [$search]));
            });
        }

        $summary = $this->summary($baseQuery);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $reviews = $listQuery->with(['cycle', 'employee.user', 'manager'])->latest()->paginate($perPage);

        return response()->json([
            ...$reviews->toArray(),
            'summary' => $summary,
        ]);
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'performance_cycle_id' => 'required|exists:performance_cycles,id',
            'employee_id' => 'required|exists:employees,id',
            'manager_id' => 'required|exists:users,id',
            'status' => 'nullable|string|in:pending,self_review,manager_review,completed',
            'overall_score' => 'nullable|numeric|min:0|max:100|required_if:status,completed',
            'summary' => 'nullable|string',
        ]);

        $validated['status'] = $validated['status'] ?? 'pending';

        $review = PerformanceReview::create($validated);
        $review->load(['cycle', 'employee.user', 'manager']);

        if ($review->status === 'completed') {
            $this->recommend($review);
        }

        if ($review->employee?->user) {
            $cycleName = $review->cycle?->name ?? 'the current cycle';

            app(NotificationService::class)->forEmployee(
                $review->employee,
                'performance_review_created',
                'Performance review scheduled',
                "A performance review has been scheduled for you in cycle {$cycleName}.",
                ['performance_review_id' => $review->id, 'performance_cycle_id' => $review->performance_cycle_id]
            );
        }

        return response()->json($review, 201);
    }

    public function show(Request $request, PerformanceReview $performanceReview)
    {
        abort_unless($this->canAccess($request->user(), $performanceReview), 403, 'You do not have access to this review.');

        $payload = $this->sanitizeFeedbacks($this->loadReview($performanceReview), $request->user())->toArray();

        // Learning & training evidence so a reviewer sees what the employee
        // actually did, plus the recommendations this review generated.
        $payload['learning_summary'] = $this->learningSummary($performanceReview->employee);
        $payload['training_summary'] = $this->trainingSummary($performanceReview->employee);
        $payload['recommendations'] = $performanceReview->employee
            ? Recommendation::where('employee_id', $performanceReview->employee_id)
                ->with(['competency:id,name', 'course:id,title', 'training:id,title'])
                ->latest()->take(10)->get()
            : [];

        return response()->json($payload);
    }

    private function learningSummary(?Employee $employee): array
    {
        if (! $employee) {
            return ['courses_completed' => 0, 'courses_in_progress' => 0, 'lessons_completed' => 0, 'certificates' => 0, 'exam_pass_rate' => null];
        }

        $enrollments = Enrollment::where('employee_id', $employee->id)
            ->where('status', '!=', 'dropped')->whereHas('course')->get(['id', 'status', 'certificate_granted_at']);

        $lessons = Progress::whereIn('enrollment_id', $enrollments->pluck('id'))
            ->where('is_completed', true)->count();

        $attempts = ExamAttempt::where('employee_id', $employee->id)->where('status', 'graded');

        return [
            'courses_completed' => (int) $enrollments->where('status', 'completed')->count(),
            'courses_in_progress' => (int) $enrollments->where('status', '!=', 'completed')->count(),
            'lessons_completed' => $lessons,
            'certificates' => (int) $enrollments->whereNotNull('certificate_granted_at')->count(),
            'exam_pass_rate' => ($graded = (clone $attempts)->count()) > 0
                ? round((clone $attempts)->where('passed', true)->count() / $graded * 100, 1)
                : null,
        ];
    }

    private function trainingSummary(?Employee $employee): array
    {
        if (! $employee) {
            return ['sessions_attended' => 0, 'sessions_scheduled' => 0, 'certificates' => 0];
        }

        $marks = Attendance::where('employee_id', $employee->id)->whereHas('session.training')->get(['status', 'certificate_granted_at']);

        return [
            'sessions_attended' => (int) $marks->whereIn('status', Attendance::ATTENDED)->count(),
            'sessions_scheduled' => (int) $marks->count(),
            'certificates' => (int) $marks->whereNotNull('certificate_granted_at')->count(),
        ];
    }

    public function update(Request $request, PerformanceReview $performanceReview)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'performance_cycle_id' => 'sometimes|exists:performance_cycles,id',
            'employee_id' => 'sometimes|exists:employees,id',
            'manager_id' => 'sometimes|exists:users,id',
            'status' => 'nullable|string|in:pending,self_review,manager_review,completed',
            'overall_score' => 'nullable|numeric|min:0|max:100|required_if:status,completed',
            'summary' => 'nullable|string',
        ]);

        $becameCompleted = ($validated['status'] ?? null) === 'completed'
            && $performanceReview->status !== 'completed';

        $performanceReview->update($validated);

        if ($becameCompleted) {
            $this->recommend($performanceReview);
        }

        return response()->json($this->sanitizeFeedbacks($this->loadReview($performanceReview->fresh()), $request->user()));
    }

    public function addAssessor(Request $request, PerformanceReview $performanceReview)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'assessor_id' => 'required|exists:users,id',
            'assessment_type' => 'required|string|in:self,manager,peer',
            'score' => 'nullable|numeric|min:0|max:100',
            'comments' => 'nullable|string',
            'completed_at' => 'nullable|date',
        ]);

        abort_if(
            $performanceReview->assessors()->where('assessor_id', $validated['assessor_id'])->exists(),
            422,
            'Already an assessor on this review.'
        );
        abort_if(
            (int) $performanceReview->employee?->user_id === (int) $validated['assessor_id'],
            422,
            'The reviewed employee cannot be an assessor.'
        );

        $validated['performance_review_id'] = $performanceReview->id;

        $assessor = ReviewAssessor::create($validated);

        return response()->json($assessor->load('assessor'), 201);
    }

    public function submitFeedback(Request $request, PerformanceReview $performanceReview)
    {
        abort_unless($this->canAccess($request->user(), $performanceReview), 403, 'You cannot submit feedback for this review.');

        $validated = $request->validate([
            'to_user_id' => 'required|exists:users,id',
            'feedback_type' => 'required|string|in:positive,constructive,general',
            'content' => 'required|string',
            'is_anonymous' => 'nullable|boolean',
        ]);

        // Feedback only goes to the people on this review: the reviewed
        // employee, the review's manager or one of its assessors.
        $participants = $performanceReview->assessors()->pluck('assessor_id')
            ->push($performanceReview->manager_id, $performanceReview->employee?->user_id)
            ->filter();
        abort_unless($participants->contains($validated['to_user_id']), 422, 'That person is not part of this review.');

        $feedback = Feedback::create([
            'performance_review_id' => $performanceReview->id,
            'from_user_id' => Auth::id(),
            'to_user_id' => $validated['to_user_id'],
            'feedback_type' => $validated['feedback_type'],
            'content' => $validated['content'],
            'is_anonymous' => $validated['is_anonymous'] ?? false,
        ]);

        $feedback->load(['fromUser', 'toUser']);
        $this->maskAuthor($feedback, $performanceReview, $request->user());

        return response()->json($feedback, 201);
    }

    private function visibleQuery(User $user): Builder
    {
        if ($this->isManager($user)) {
            return PerformanceReview::query();
        }

        $employeeId = $user->employee?->id;

        return PerformanceReview::query()->where(function (Builder $query) use ($user, $employeeId) {
            if ($employeeId) {
                $query->where('employee_id', $employeeId);
            }

            $query->orWhere('manager_id', $user->id)
                ->orWhereHas('assessors', fn (Builder $assessor) => $assessor->where('assessor_id', $user->id));
        });
    }

    private function summary(Builder $query): array
    {
        $counts = $query
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return [
            'total' => (int) $counts->sum(),
            'pending' => (int) ($counts['pending'] ?? 0),
            'self_review' => (int) ($counts['self_review'] ?? 0),
            'manager_review' => (int) ($counts['manager_review'] ?? 0),
            'completed' => (int) ($counts['completed'] ?? 0),
        ];
    }

    private function canAccess(User $user, PerformanceReview $review): bool
    {
        if ($this->isManager($user)) {
            return true;
        }

        if ($review->manager_id === $user->id) {
            return true;
        }

        if ($review->assessors()->where('assessor_id', $user->id)->exists()) {
            return true;
        }

        $employeeId = $user->employee?->id;

        return $employeeId && $review->employee_id === $employeeId;
    }

    private function isManager(User $user): bool
    {
        return $user->hasAnyRole(['Admin']);
    }

    /**
     * Completing a review writes development recommendations for the employee's
     * weak competencies and lets them know. Generation is deduped inside.
     */
    private function recommend(PerformanceReview $review): void
    {
        $created = app(ReviewRecommendationService::class)->generateFor($review);

        if ($created->isEmpty() || ! $review->employee?->user) {
            return;
        }

        app(NotificationService::class)->forEmployee(
            $review->employee,
            'performance_recommendation',
            'Development recommendations added',
            "Your latest review added {$created->count()} course/training recommendation(s) — see Performance → Your next steps.",
            ['performance_review_id' => $review->id, 'recommendations' => $created->pluck('id')->all()]
        );
    }

    private function loadReview(PerformanceReview $review): PerformanceReview
    {
        return $review->load([
            'cycle',
            'employee.user',
            'manager',
            'assessors.assessor',
            'feedbacks.fromUser',
            'feedbacks.toUser',
        ]);
    }

    /**
     * Anonymous feedback must not leak its author: anyone but an Admin, the
     * review's manager and the author themself gets a null author.
     */
    private function sanitizeFeedbacks(PerformanceReview $review, User $viewer): PerformanceReview
    {
        $review->feedbacks->each(fn (Feedback $feedback) => $this->maskAuthor($feedback, $review, $viewer));

        return $review;
    }

    private function maskAuthor(Feedback $feedback, PerformanceReview $review, User $viewer): void
    {
        $privileged = $this->isManager($viewer)
            || $review->manager_id === $viewer->id
            || $feedback->from_user_id === $viewer->id;

        if ($feedback->is_anonymous && ! $privileged) {
            $feedback->from_user_id = null;
            $feedback->setRelation('fromUser', null);
        }
    }
}
