<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\Exam;
use App\Models\Training;
use App\Models\TrainingSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class TrainingController extends Controller
{
    use HandlesArchive;

    protected string $archiveModel = Training::class;

    public function index(Request $request)
    {
        $listQuery = Training::query();
        $listQuery = $this->applyArchivedFilter($listQuery, $request);

        // A Trainer only ever sees the trainings they are assigned to.
        if ($this->isTrainer($request)) {
            $listQuery->where('trainer_id', $request->user()->id);
        }

        if ($request->filled('is_mandatory')) {
            $isMandatory = filter_var($request->input('is_mandatory'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isMandatory !== null) {
                $listQuery->where('is_mandatory', $isMandatory);
            }
        }

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $listQuery->where(function (Builder $q) use ($search) {
                $q->whereRaw('LOWER(title) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(trainer) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(location) LIKE ?', [$search]);
            });
        }

        $summary = $this->summary($listQuery);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        // The page lists each session's attendees, so they have to come with the sessions.
        // An employee only gets their own attendance, not their colleagues'.
        $trainings = $listQuery->with(['course', 'sessions.attendances' => $this->attendanceRows($request), 'sessions.attendances.employee.user'])->withCount('sessions')->latest()->paginate($perPage);
        $trainings->getCollection()->each(fn (Training $training) => $this->stampExamStatus($training));

        return response()->json([
            ...$trainings->toArray(),
            'summary' => $summary,
        ]);
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'trainer' => 'nullable|string|max:255',
            'trainer_id' => 'nullable|exists:users,id',
            'course_id' => 'nullable|exists:courses,id',
            'competency_id' => 'nullable|exists:competencies,id',
            'location' => 'nullable|string|max:255',
            'is_mandatory' => 'nullable|boolean',
        ]);

        $validated['is_mandatory'] = $validated['is_mandatory'] ?? false;

        $training = Training::create($validated);

        return response()->json($training->load('sessions'), 201);
    }

    public function show(Request $request, Training $training)
    {
        abort_if($this->isTrainer($request) && (int) $training->trainer_id !== (int) $request->user()->id, 404);

        $training->load(['course', 'sessions.attendances' => $this->attendanceRows($request), 'sessions.attendances.employee']);
        $this->stampExamStatus($training);

        return response()->json($training);
    }

    public function update(Request $request, Training $training)
    {
        $this->requireAdminOrAssignedTrainer($request, $training->trainer_id);

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'trainer' => 'nullable|string|max:255',
            'trainer_id' => 'nullable|exists:users,id',
            'course_id' => 'sometimes|nullable|exists:courses,id',
            'competency_id' => 'sometimes|nullable|exists:competencies,id',
            'location' => 'nullable|string|max:255',
            'is_mandatory' => 'sometimes|boolean',
        ]);

        // Assigning the trainer account is an Admin call; anyone else who
        // sends trainer_id simply has it ignored.
        if (! $this->isAdmin($request)) {
            unset($validated['trainer_id']);
        }

        $training->update($validated);

        return response()->json($training->load('sessions'));
    }

    public function addSession(Request $request, $training)
    {
        $this->requireManagerOrHigher($request);

        // The panel wants a 422, not the binding's 404, for a child under an archived parent.
        $training = Training::withArchived()->findOrFail($training);
        abort_if($training->isArchived(), 422, 'This training is archived.');

        $validated = $request->validate([
            'start_time' => 'required|date',
            'end_time' => 'required|date|after_or_equal:start_time',
            'capacity' => 'nullable|integer|min:0',
            'status' => 'nullable|string|in:scheduled,ongoing,completed,cancelled',
        ]);

        $validated['training_id'] = $training->id;
        // An empty capacity field arrives as null; the column means "no limit" as 0.
        $validated['capacity'] ??= 0;

        $session = TrainingSession::create($validated);

        return response()->json($session->load('training'), 201);
    }

    public function getSessions(Request $request, Training $training)
    {
        abort_if($this->isTrainer($request) && (int) $training->trainer_id !== (int) $request->user()->id, 404);

        return response()->json($training->sessions()->with(['attendances' => $this->attendanceRows($request), 'attendances.employee'])->orderBy('start_time')->get());
    }

    public function updateSession(Request $request, Training $training, TrainingSession $session)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'start_time' => 'sometimes|date',
            'end_time' => 'sometimes|date|after_or_equal:start_time',
            'capacity' => 'nullable|integer|min:0',
            'status' => 'nullable|string|in:scheduled,ongoing,completed,cancelled',
        ]);

        if (array_key_exists('capacity', $validated)) {
            $validated['capacity'] ??= 0;
        }

        $session->update($validated);

        return response()->json($session->load('attendances.employee'));
    }

    // Scalar ids: an archived session must still restore, which the bound model could never reach.
    public function archiveSession(Request $request, $training, $session)
    {
        $this->requireManagerOrHigher($request);
        $request->validate(['reason' => 'nullable|string|max:255']);

        $session = TrainingSession::findOrFail($session);
        abort_unless($session->training_id == $training, 404);

        $reason = $request->string('reason')->trim()->value() ?: null;
        $session->archive($request->user(), $reason);

        return response()->json([
            'message' => 'Session archived.',
            'data' => $session,
        ]);
    }

    public function restoreSession(Request $request, $training, $session)
    {
        $this->requireManagerOrHigher($request);

        $session = TrainingSession::withArchived()->findOrFail($session);
        abort_unless($session->training_id == $training, 404);
        $session->restore();

        return response()->json([
            'message' => 'Session restored.',
            'data' => $session,
        ]);
    }

    // 'passed' | 'failed' | 'not_taken' | null (no published exam) on each
    // attendee row — the roster's Certificate column keys off it.
    private function stampExamStatus(Training $training): void
    {
        $employeeIds = $training->sessions->flatMap(fn ($session) => $session->attendances->pluck('employee_id'))->filter();
        if ($employeeIds->isEmpty()) {
            return;
        }
        $map = Exam::examStatusMap($training, $employeeIds);
        $training->sessions->each(fn ($session) => $session->attendances->each(
            fn ($attendance) => $attendance->setAttribute('exam_status', $map[$attendance->employee_id] ?? null)
        ));
    }

    private function summary(Builder $query): array
    {
        $trainingIds = (clone $query)->select('id');

        return [
            'total' => (int) (clone $query)->count(),
            'mandatory' => (int) (clone $query)->where('is_mandatory', true)->count(),
            'optional' => (int) (clone $query)->where('is_mandatory', false)->count(),
            'sessions_total' => (int) TrainingSession::whereIn('training_id', $trainingIds)->count(),
        ];
    }
}
