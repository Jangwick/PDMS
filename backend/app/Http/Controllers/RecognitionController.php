<?php

namespace App\Http\Controllers;

use App\Models\Recognition;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RecognitionController extends Controller
{
    public function index(Request $request)
    {
        $query = Recognition::with(['fromEmployee.user', 'toEmployee.user', 'category', 'badge', 'approver']);

        if ($request->has('from_employee_id')) {
            $query->where('from_employee_id', $request->input('from_employee_id'));
        }

        if ($request->has('to_employee_id')) {
            $query->where('to_employee_id', $request->input('to_employee_id'));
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
            'from_employee_id' => 'required|exists:employees,id',
            'to_employee_id' => 'required|exists:employees,id',
            'recognition_category_id' => 'nullable|exists:recognition_categories,id',
            'badge_id' => 'nullable|exists:badges,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'points' => 'nullable|integer|min:0',
            'status' => 'nullable|string|in:pending,approved,rejected',
            'recognized_at' => 'nullable|date',
        ]);

        $validated['status'] = $validated['status'] ?? 'pending';

        $recognition = Recognition::create($validated);

        return response()->json($recognition->load(['fromEmployee.user', 'toEmployee.user', 'category', 'badge', 'approver']), 201);
    }

    public function show(Recognition $recognition)
    {
        return response()->json($recognition->load(['fromEmployee.user', 'toEmployee.user', 'category', 'badge', 'approver']));
    }

    public function update(Request $request, Recognition $recognition)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'from_employee_id' => 'sometimes|exists:employees,id',
            'to_employee_id' => 'sometimes|exists:employees,id',
            'recognition_category_id' => 'nullable|exists:recognition_categories,id',
            'badge_id' => 'nullable|exists:badges,id',
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'points' => 'nullable|integer|min:0',
            'status' => 'nullable|string|in:pending,approved,rejected',
            'recognized_at' => 'nullable|date',
        ]);

        $recognition->update($validated);

        return response()->json($recognition->load(['fromEmployee.user', 'toEmployee.user', 'category', 'badge', 'approver']));
    }

    public function destroy(Request $request, Recognition $recognition)
    {
        $this->requireManagerOrHigher($request);

        $recognition->delete();

        return response()->json(['message' => 'Recognition deleted successfully.']);
    }

    public function approve(Request $request, Recognition $recognition)
    {
        $this->requireManagerOrHigher($request);

        $recognition->update([
            'status' => 'approved',
            'approved_by' => Auth::id(),
            'approved_at' => now(),
        ]);

        return response()->json($recognition->load(['fromEmployee.user', 'toEmployee.user', 'category', 'badge', 'approver']));
    }

    public function reject(Request $request, Recognition $recognition)
    {
        $this->requireManagerOrHigher($request);

        $recognition->update([
            'status' => 'rejected',
            'approved_by' => Auth::id(),
            'approved_at' => now(),
        ]);

        return response()->json($recognition->load(['fromEmployee.user', 'toEmployee.user', 'category', 'badge', 'approver']));
    }
}
