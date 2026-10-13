<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\MlPrediction;
use App\Models\SuccessionPosition;
use App\Models\SuccessorPool;
use App\Services\ReadinessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

class SuccessorController extends Controller
{
    use HandlesArchive;

    protected string $archiveModel = SuccessorPool::class;

    public function index(Request $request)
    {
        $this->requireManagerOrHigher($request);

        // Pool rows go with their position and their employee.
        $listQuery = SuccessorPool::query()->whereHas('successionPosition')->whereHas('employee');
        $listQuery = $this->applyArchivedFilter($listQuery, $request);

        if ($request->filled('succession_position_id')) {
            $listQuery->where('succession_position_id', $request->input('succession_position_id'));
        }

        if ($request->filled('employee_id')) {
            $listQuery->where('employee_id', $request->input('employee_id'));
        }

        if ($request->filled('readiness_level')) {
            $listQuery->where('readiness_level', $request->input('readiness_level'));
        }

        if ($request->filled('status')) {
            $listQuery->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->input('search'))).'%';
            $listQuery->where(function (Builder $q) use ($search) {
                $q->whereHas('employee.user', fn (Builder $employee) => $employee->whereRaw('LOWER(name) LIKE ?', [$search]))
                    ->orWhereHas('successionPosition.jobPosition', fn (Builder $jobPosition) => $jobPosition->whereRaw('LOWER(title) LIKE ?', [$search]));
            });
        }

        $summary = $this->summary($listQuery);

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $successors = $listQuery->with(['successionPosition.jobPosition', 'employee.user', 'addedBy'])
            ->latest()
            ->paginate($perPage);

        return response()->json([
            ...$successors->toArray(),
            'summary' => $summary,
        ]);
    }

    public function store(Request $request)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'succession_position_id' => 'required|exists:succession_positions,id',
            'employee_id' => 'required|exists:employees,id',
            'readiness_level' => 'nullable|string|in:not_ready,ready,high_potential',
            'status' => 'nullable|string|in:active,on_hold,withdrawn',
            'notes' => 'nullable|string',
        ]);

        // `exists` ignores the archive scope, so an archived position passes validation; reject it here.
        if (isset($validated['succession_position_id'])) {
            abort_if(
                SuccessionPosition::withArchived()->findOrFail($validated['succession_position_id'])->isArchived(),
                422,
                'This succession position is archived.'
            );
        }

        $validated['added_by'] = Auth::id();
        $validated['status'] = $validated['status'] ?? 'active';
        $validated['readiness_level'] = $validated['readiness_level'] ?? 'not_ready';

        // The unique key covers archived rows too: a repeat add returns the
        // existing candidate — restored first when it had been removed —
        // instead of hitting a unique violation.
        $existing = SuccessorPool::withArchived()
            ->where('succession_position_id', $validated['succession_position_id'])
            ->where('employee_id', $validated['employee_id'])
            ->first();

        if ($existing) {
            $restored = false;
            if ($existing->isArchived()) {
                $existing->restore();
                $existing->update(Arr::except($validated, ['succession_position_id', 'employee_id']));
                $restored = true;
            }

            return response()->json([
                'successor' => $existing->load(['successionPosition.jobPosition', 'employee.user', 'addedBy']),
                'message' => $restored ? 'Already in the pool — restored.' : 'Already in the pool.',
            ]);
        }

        $successor = SuccessorPool::create($validated);

        return response()->json($successor->load(['successionPosition.jobPosition', 'employee.user', 'addedBy']), 201);
    }

    public function show(Request $request, SuccessorPool $successor)
    {
        $this->requireManagerOrHigher($request);

        return response()->json($successor->load(['successionPosition.jobPosition', 'employee.user', 'addedBy']));
    }

    public function update(Request $request, SuccessorPool $successor)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'succession_position_id' => 'sometimes|exists:succession_positions,id',
            'employee_id' => 'sometimes|exists:employees,id',
            'readiness_level' => 'nullable|string|in:not_ready,ready,high_potential',
            'status' => 'nullable|string|in:active,on_hold,withdrawn',
            'notes' => 'nullable|string',
        ]);

        $successor->update($validated);

        return response()->json($successor->load(['successionPosition.jobPosition', 'employee.user', 'addedBy']));
    }

    public function addCandidate(Request $request)
    {
        return $this->store($request);
    }

    // The route stays a DELETE, but the row is archived, not destroyed.
    public function removeCandidate(Request $request, SuccessorPool $successor)
    {
        $this->requireManagerOrHigher($request);

        $successor->archive($request->user(), 'Removed from candidate pool');

        return response()->json([
            'message' => 'Successor candidate removed from the pool.',
            'data' => $successor,
        ]);
    }

    public function updateReadiness(Request $request, SuccessorPool $successor)
    {
        $this->requireManagerOrHigher($request);

        $validated = $request->validate([
            'readiness_level' => 'required|string|in:not_ready,ready,high_potential',
            'status' => 'nullable|string|in:active,on_hold,withdrawn',
            'notes' => 'nullable|string',
            'override_reason' => 'nullable|string|max:500',
        ]);

        // Once a calculated basis exists, picking a different level is an
        // override and must be justified; matching the suggestion clears the
        // flag. Without a basis the reason is stored as given (or untouched).
        $suggested = $successor->basis['level'] ?? null;
        if ($suggested !== null) {
            $overriding = $validated['readiness_level'] !== $suggested;
            if ($overriding && ! ($validated['override_reason'] ?? null)) {
                return response()->json(['message' => 'Give a reason for overriding the calculated readiness.'], 422);
            }
            $validated['override_reason'] = $overriding ? $validated['override_reason'] : null;
        }

        $successor->update($validated);

        // Phase 6: when the basis carried an m1 suggestion, record on the
        // latest logged prediction whether the stored level followed it (the
        // follow rate feeds the AI Models page).
        if (isset($successor->basis['ml'])) {
            $prediction = MlPrediction::where('employee_id', $successor->employee_id)
                ->where('model', 'm1')
                ->latest('id')
                ->first();

            if ($prediction !== null) {
                $prediction->update([
                    'followed' => $successor->readiness_level === $prediction->predicted_label,
                ]);
            }
        }

        return response()->json($successor->load(['successionPosition.jobPosition', 'employee.user', 'addedBy']));
    }

    /**
     * Recompute the candidate's readiness basis (ReadinessService, Phase 5).
     * The suggestion always overwrites basis + level; a previous override_reason
     * is kept as history even though the level is reset to the suggestion.
     */
    public function recalculateReadiness(Request $request, SuccessorPool $successor)
    {
        $this->requireManagerOrHigher($request);

        // Resolve past the archive scopes so a closed position still explains its basis.
        $successor->loadMissing('employee');
        $successionPosition = $successor->successionPosition()->withArchived()->first();
        $position = $successionPosition?->jobPosition()->withArchived()->first();
        abort_if(
            $successor->employee === null || $position === null,
            422,
            'The successor needs an employee and a job position before readiness can be calculated.'
        );

        $basis = app(ReadinessService::class)->calculate($successor->employee, $position, $successionPosition);

        $successor->update([
            'basis' => $basis,
            'basis_calculated_at' => now(),
            'readiness_level' => $basis['level'],
        ]);

        $successor->load(['successionPosition.jobPosition', 'employee.user', 'addedBy']);

        return response()->json([
            ...$successor->toArray(),
            'overridden' => $successor->readiness_level !== ($successor->basis['level'] ?? $successor->readiness_level),
        ]);
    }

    private function summary(Builder $query): array
    {
        $readinessCounts = (clone $query)
            ->selectRaw('readiness_level, count(*) as aggregate')
            ->groupBy('readiness_level')
            ->pluck('aggregate', 'readiness_level');

        return [
            'total' => (int) $readinessCounts->sum(),
            'not_ready' => (int) ($readinessCounts['not_ready'] ?? 0),
            'high_potential' => (int) ($readinessCounts['high_potential'] ?? 0),
            'ready' => (int) ($readinessCounts['ready'] ?? 0),
        ];
    }
}
