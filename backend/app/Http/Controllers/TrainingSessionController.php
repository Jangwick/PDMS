<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Evaluation;
use App\Models\TrainingSession;
use Illuminate\Http\Request;

class TrainingSessionController extends Controller
{
    public function index(Request $request)
    {
        $query = TrainingSession::with(['training', 'attendances.employee', 'evaluations']);

        if ($request->has('training_id')) {
            $query->where('training_id', $request->input('training_id'));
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

        return response()->json($attendance->load('employee'), 201);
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
}
