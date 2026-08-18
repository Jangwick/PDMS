<?php

namespace App\Http\Controllers;

use App\Models\PerformanceCycle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PerformanceCycleController extends Controller
{
    public function index(Request $request)
    {
        $query = PerformanceCycle::with('creator');

        if ($request->has('status')) {
            $query->where('status', $request->input('status'));
        }

        return response()->json($query->paginate($request->input('per_page', 20)));
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'status' => 'nullable|string|in:planning,active,closed',
        ]);

        $validated['status'] = $validated['status'] ?? 'planning';
        $validated['created_by'] = Auth::id();

        $cycle = PerformanceCycle::create($validated);

        return response()->json($cycle->load('creator'), 201);
    }

    public function show(PerformanceCycle $performanceCycle)
    {
        return response()->json($performanceCycle->load(['creator', 'reviews.employee.user', 'reviews.manager']));
    }

    public function update(Request $request, PerformanceCycle $performanceCycle)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'start_date' => 'sometimes|date',
            'end_date' => 'sometimes|date|after_or_equal:start_date',
            'status' => 'nullable|string|in:planning,active,closed',
        ]);

        $performanceCycle->update($validated);

        return response()->json($performanceCycle->load('creator'));
    }

    public function destroy(Request $request, PerformanceCycle $performanceCycle)
    {
        $this->requireManagerOrHigher($request);

        $performanceCycle->delete();

        return response()->json(['message' => 'Performance cycle deleted successfully.']);
    }
}
