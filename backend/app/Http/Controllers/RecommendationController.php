<?php

namespace App\Http\Controllers;

use App\Models\Recommendation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class RecommendationController extends Controller
{
    public function index(Request $request)
    {
        $query = Recommendation::with(['competency:id,name', 'course:id,title', 'training:id,title', 'employee.user:id,name'])
            ->latest();

        // Employees only ever see their own; an Admin may filter or see all.
        if (! $this->isAdmin($request)) {
            $query->where('employee_id', $this->ownEmployeeId($request));
        } elseif ($request->filled('employee_id')) {
            $query->where('employee_id', $request->input('employee_id'));
        }

        // ?scope=open hides accepted/dismissed rows; default returns everything.
        if ($request->input('scope') === 'open') {
            $query->open();
        }

        return response()->json($query->paginate(min(max((int) $request->input('per_page', 20), 1), 100)));
    }

    public function accept(Request $request, Recommendation $recommendation)
    {
        $this->requireAdminOrOwner($request, $recommendation->employee_id);

        $recommendation->update([
            'is_accepted' => true,
            'accepted_at' => now(),
            'dismissed_at' => null,
        ]);

        return response()->json($recommendation->load(['competency:id,name', 'course:id,title', 'training:id,title']));
    }

    public function dismiss(Request $request, Recommendation $recommendation)
    {
        $this->requireAdminOrOwner($request, $recommendation->employee_id);

        $recommendation->update(['dismissed_at' => now()]);

        return response()->json($recommendation);
    }
}
