<?php

namespace App\Http\Controllers;

use App\Models\Training;
use App\Models\TrainingSession;
use Illuminate\Http\Request;

class TrainingController extends Controller
{
    public function index(Request $request)
    {
        $query = Training::with('sessions.attendances.employee.user');

        if ($request->has('is_mandatory')) {
            $query->where('is_mandatory', $request->input('is_mandatory'));
        }

        return response()->json($query->paginate(20));
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'trainer' => 'nullable|string|max:255',
            'location' => 'nullable|string|max:255',
            'is_mandatory' => 'nullable|boolean',
        ]);

        $validated['is_mandatory'] = $validated['is_mandatory'] ?? false;

        $training = Training::create($validated);

        return response()->json($training->load('sessions'), 201);
    }

    public function show(Training $training)
    {
        return response()->json($training->load('sessions.attendances.employee'));
    }

    public function update(Request $request, Training $training)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'trainer' => 'nullable|string|max:255',
            'location' => 'nullable|string|max:255',
            'is_mandatory' => 'sometimes|boolean',
        ]);

        $training->update($validated);

        return response()->json($training->load('sessions'));
    }

    public function destroy(Request $request, Training $training)
    {
        $this->requireManagerOrHigher($request);

        $training->delete();

        return response()->json(['message' => 'Training deleted successfully.']);
    }

    public function addSession(Request $request, Training $training)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'start_time' => 'required|date',
            'end_time' => 'required|date|after_or_equal:start_time',
            'capacity' => 'nullable|integer|min:0',
            'status' => 'nullable|string|in:scheduled,ongoing,completed,cancelled',
        ]);

        $validated['training_id'] = $training->id;

        $session = TrainingSession::create($validated);

        return response()->json($session->load('training'), 201);
    }

    public function getSessions(Training $training)
    {
        return response()->json($training->sessions()->with('attendances.employee')->orderBy('start_time')->get());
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

        $session->update($validated);

        return response()->json($session->load('attendances.employee'));
    }

    public function destroySession(Request $request, Training $training, TrainingSession $session)
    {
        $this->requireManagerOrHigher($request);

        $session->delete();

        return response()->json(['message' => 'Session deleted successfully.']);
    }
}
