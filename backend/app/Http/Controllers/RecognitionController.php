<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\Badge;
use App\Models\Recognition;
use App\Models\RecognitionCategory;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RecognitionController extends Controller
{
    use HandlesArchive;

    protected string $archiveModel = Recognition::class;

    public function index(Request $request)
    {
        // A recognition disappears with either employee it belongs to.
        $listQuery = Recognition::query()->whereHas('fromEmployee')->whereHas('toEmployee');
        $listQuery = $this->applyArchivedFilter($listQuery, $request);

        if ($request->filled('from_employee_id')) {
            $listQuery->where('from_employee_id', $request->input('from_employee_id'));
        }

        if ($request->filled('to_employee_id')) {
            $listQuery->where('to_employee_id', $request->input('to_employee_id'));
        }

        // What the caller themselves received, for their dashboard.
        if ($request->boolean('mine')) {
            $listQuery->where('to_employee_id', $this->ownEmployeeId($request));
        }

        if ($request->filled('status')) {
            $listQuery->where('status', $request->input('status'));
        }

        if ($request->filled('recognition_category_id')) {
            $listQuery->where('recognition_category_id', $request->input('recognition_category_id'));
        }

        if ($request->filled('badge_id')) {
            $listQuery->where('badge_id', $request->input('badge_id'));
        }

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $listQuery->where(function (Builder $q) use ($search) {
                $q->whereRaw('LOWER(title) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$search])
                    ->orWhereHas('fromEmployee.user', fn (Builder $employee) => $employee->whereRaw('LOWER(name) LIKE ?', [$search]))
                    ->orWhereHas('toEmployee.user', fn (Builder $employee) => $employee->whereRaw('LOWER(name) LIKE ?', [$search]))
                    ->orWhereHas('category', fn (Builder $category) => $category->whereRaw('LOWER(name) LIKE ?', [$search]))
                    ->orWhereHas('badge', fn (Builder $badge) => $badge->whereRaw('LOWER(name) LIKE ?', [$search]));
            });
        }

        $summary = $this->summary($listQuery);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $recognitions = $listQuery->with(['fromEmployee.user', 'toEmployee.user', 'category', 'badge', 'approver'])
            ->latest('recognized_at')
            ->paginate($perPage);

        return response()->json([
            ...$recognitions->toArray(),
            'summary' => $summary,
        ]);
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'from_employee_id' => 'nullable|exists:employees,id',
            'to_employee_id' => 'required|exists:employees,id',
            'recognition_category_id' => 'nullable|exists:recognition_categories,id',
            'badge_id' => 'nullable|exists:badges,id',
            // Granting a badge or a category needs no title of its own: it takes the award's name.
            'title' => 'nullable|required_without_all:badge_id,recognition_category_id|string|max:255',
            'description' => 'nullable|string',
            'points' => 'nullable|integer|min:0',
            'status' => 'nullable|string|in:pending,approved,rejected',
            'recognized_at' => 'nullable|date',
        ]);

        // A grant comes from the Admin making it.
        $validated['from_employee_id'] ??= $this->ownEmployeeId($request) ?: null;
        abort_unless($validated['from_employee_id'], 422, 'Your account has no employee profile to give recognition from. Choose who it is from.');

        $award = Badge::find($validated['badge_id'] ?? null) ?? RecognitionCategory::find($validated['recognition_category_id'] ?? null);
        $validated['title'] ??= $award?->name;
        $validated['points'] ??= (int) $award?->points;
        $validated['recognized_at'] ??= now();
        $validated['status'] = $validated['status'] ?? 'pending';
        if ($validated['status'] === 'approved') {
            $validated['approved_by'] = Auth::id();
            $validated['approved_at'] = now();
        }
        $recognition = Recognition::create($validated);
        $recognition->load(['fromEmployee.user', 'toEmployee.user', 'category', 'badge', 'approver']);

        if ($recognition->toEmployee?->user && $recognition->to_employee_id !== $recognition->from_employee_id) {
            $fromName = $recognition->fromEmployee?->user?->name ?? 'someone';

            app(NotificationService::class)->forEmployee(
                $recognition->toEmployee,
                'recognition_received',
                'You received recognition',
                "You received \"{$recognition->title}\" from {$fromName}.",
                ['recognition_id' => $recognition->id, 'from_employee_id' => $recognition->from_employee_id]
            );
        }

        return response()->json($recognition, 201);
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

    private function summary(Builder $query): array
    {
        $statusCounts = (clone $query)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $totalPoints = (int) (clone $query)->sum('points');

        return [
            'total' => (int) $statusCounts->sum(),
            'pending' => (int) ($statusCounts['pending'] ?? 0),
            'approved' => (int) ($statusCounts['approved'] ?? 0),
            'rejected' => (int) ($statusCounts['rejected'] ?? 0),
            'total_points' => $totalPoints,
        ];
    }
}
