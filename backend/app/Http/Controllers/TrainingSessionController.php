<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Evaluation;
use App\Models\TrainingSession;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class TrainingSessionController extends Controller
{
    public function index(Request $request)
    {
        $listQuery = TrainingSession::query();

        if ($request->filled('training_id')) {
            $listQuery->where('training_id', $request->input('training_id'));
        }

        if ($request->filled('status')) {
            $listQuery->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $listQuery->where(function (Builder $q) use ($search) {
                $q->whereHas('training', fn (Builder $training) => $training->whereRaw('LOWER(title) LIKE ?', [$search]))
                    ->orWhereHas('attendances.employee.user', fn (Builder $employee) => $employee->whereRaw('LOWER(name) LIKE ?', [$search]));
            });
        }

        $summary = $this->summary($listQuery);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $sessions = $listQuery->with(['training', 'attendances.employee', 'evaluations'])->orderBy('start_time')->paginate($perPage);

        return response()->json([
            ...$sessions->toArray(),
            'summary' => $summary,
        ]);
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'training_id' => 'required|exists:trainings,id',
            'start_time' => 'required|date',
            'end_time' => 'required|date|after_or_equal:start_time',
            'capacity' => 'nullable|integer|min:0',
            'status' => 'nullable|string|in:scheduled,ongoing,completed,cancelled',
        ]);

        $validated['status'] = $validated['status'] ?? 'scheduled';

        $session = TrainingSession::create($validated);

        return response()->json($session->load('training'), 201);
    }

    public function show(TrainingSession $trainingSession)
    {
        return response()->json($trainingSession->load([
            'training',
            'attendances.employee',
            'evaluations.employee',
        ]));
    }

    public function update(Request $request, TrainingSession $trainingSession)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'training_id' => 'sometimes|exists:trainings,id',
            'start_time' => 'sometimes|date',
            'end_time' => 'sometimes|date|after_or_equal:start_time',
            'capacity' => 'nullable|integer|min:0',
            'status' => 'nullable|string|in:scheduled,ongoing,completed,cancelled',
        ]);

        $trainingSession->update($validated);

        return response()->json($trainingSession->load(['training', 'attendances.employee']));
    }

    public function destroy(Request $request, TrainingSession $trainingSession)
    {
        $this->requireManagerOrHigher($request);

        $trainingSession->delete();

        return response()->json(['message' => 'Training session deleted successfully.']);
    }

    public function getAttendees(TrainingSession $trainingSession)
    {
        return response()->json($trainingSession->attendances()->with('employee')->get());
    }

    public function markAttendance(Request $request, TrainingSession $trainingSession)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'status' => 'required|string|in:present,absent,late,excused',
            'check_in' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        $attendance = Attendance::updateOrCreate(
            [
                'training_session_id' => $trainingSession->id,
                'employee_id' => $validated['employee_id'],
            ],
            $validated
        );
        $attendance->load('employee');

        if ($attendance->wasRecentlyCreated && $attendance->employee?->user) {
            app(NotificationService::class)->forEmployee(
                $attendance->employee,
                'training_attendance_marked',
                'Training attendance recorded',
                "You have been marked as {$attendance->status} for a training session.",
                ['attendance_id' => $attendance->id, 'training_session_id' => $attendance->training_session_id]
            );
        }

        return response()->json($attendance, 201);
    }

    public function submitEvaluation(Request $request, TrainingSession $trainingSession)
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'rating' => 'required|integer|min:1|max:5',
            'comments' => 'nullable|string',
            'evaluated_at' => 'nullable|date',
        ]);

        $validated['training_session_id'] = $trainingSession->id;

        $evaluation = Evaluation::create($validated);

        return response()->json($evaluation->load(['employee']), 201);
    }

    private function summary(Builder $query): array
    {
        $statusCounts = (clone $query)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $sessionIds = (clone $query)->select('id');

        return [
            'total' => (int) $statusCounts->sum(),
            'scheduled' => (int) ($statusCounts['scheduled'] ?? 0),
            'ongoing' => (int) ($statusCounts['ongoing'] ?? 0),
            'completed' => (int) ($statusCounts['completed'] ?? 0),
            'cancelled' => (int) ($statusCounts['cancelled'] ?? 0),
            'attendees' => (int) Attendance::whereIn('training_session_id', $sessionIds)->count(),
        ];
    }
}
