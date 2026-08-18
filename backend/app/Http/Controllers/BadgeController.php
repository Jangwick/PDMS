<?php

namespace App\Http\Controllers;

use App\Models\Badge;
use Illuminate\Http\Request;

class BadgeController extends Controller
{
    public function index(Request $request)
    {
        $query = Badge::with('recognitions');

        if ($request->has('name')) {
            $query->where('name', 'like', '%'.$request->input('name').'%');
        }

        return response()->json($query->paginate(20));
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'icon' => 'nullable|string|max:255',
            'criteria' => 'nullable|string',
            'points' => 'nullable|integer|min:0',
        ]);

        $badge = Badge::create($validated);

        return response()->json($badge->load('recognitions'), 201);
    }

    public function show(Badge $badge)
    {
        return response()->json($badge->load('recognitions'));
    }

    public function update(Request $request, Badge $badge)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'icon' => 'nullable|string|max:255',
            'criteria' => 'nullable|string',
            'points' => 'nullable|integer|min:0',
        ]);

        $badge->update($validated);

        return response()->json($badge->load('recognitions'));
    }

    public function destroy(Request $request, Badge $badge)
    {
        $this->requireManagerOrHigher($request);

        $badge->delete();

        return response()->json(['message' => 'Badge deleted successfully.']);
    }
}
