<?php

namespace App\Http\Controllers;

use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $this->requireSystemAdmin($request);

        $query = AuditLog::with('user')
            ->when($request->filled('search'), function (Builder $q) use ($request) {
                $search = $request->input('search');
                $q->where(function (Builder $inner) use ($search) {
                    $inner->where('action', 'ilike', "%{$search}%")
                        ->orWhere('entity_type', 'ilike', "%{$search}%")
                        ->orWhere('description', 'ilike', "%{$search}%")
                        ->orWhereHas('user', fn ($user) => $user->where('name', 'ilike', "%{$search}%"));
                });
            })
            ->when($request->filled('user_id'), fn (Builder $q) => $q->where('user_id', $request->input('user_id')))
            ->when($request->filled('action'), fn (Builder $q) => $q->where('action', $request->input('action')))
            ->when($request->filled('entity_type'), fn (Builder $q) => $q->where('entity_type', $request->input('entity_type')))
            ->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->input('status')))
            ->when($request->filled('date_from'), fn (Builder $q) => $q->whereDate('created_at', '>=', Carbon::parse($request->input('date_from'))->toDateString()))
            ->when($request->filled('date_to'), fn (Builder $q) => $q->whereDate('created_at', '<=', Carbon::parse($request->input('date_to'))->toDateString()))
            ->orderByDesc('created_at');

        $perPage = $request->input('per_page', 15);

        $total = $query->getQuery()->getCountForPagination();
        $today = AuditLog::whereDate('created_at', today())->count();
        $failures = AuditLog::where('status', 'failure')->count();

        $paginated = $query->paginate($perPage);

        return response()->json([
            'data' => AuditLogResource::collection($paginated),
            'summary' => [
                'total' => $total,
                'today' => $today,
                'failures' => $failures,
                'per_page' => (int) $perPage,
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'from' => $paginated->firstItem(),
                'to' => $paginated->lastItem(),
                'total_count' => $paginated->total(),
            ],
        ]);
    }
}
