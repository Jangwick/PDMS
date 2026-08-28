<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Goal;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GoalController extends Controller
{
    public function index(Request $request)
    {
        $visibleGoals = $this->visibleQuery($request->user());
        $statusCounts = (clone $visibleGoals)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $overdue = (clone $visibleGoals)
            ->whereDate('due_date', '<', today())
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->count();

        $query = $this->applyFilters(clone $visibleGoals, $request)
            ->with([
                'employee.user',
                'manager',
                'assignees.employee.user',
                'updates' => fn ($updates) => $updates->oldest(),
            ])
            ->latest();

        $goals = $query->paginate(min(max((int) $request->input('per_page', 20), 1), 100));

        return response()->json([
            ...$goals->toArray(),
            'summary' => [
                'total' => (int) $statusCounts->sum(),
                'active' => (int) ($statusCounts['active'] ?? 0),
                'completed' => (int) ($statusCounts['completed'] ?? 0),
                'overdue' => $overdue,
            ],
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'employee_id' => 'nullable|exists:employees,id',
            'status' => 'nullable|string|in:draft,active,completed,cancelled',
            'due_date' => 'nullable|date',
            'weight' => 'nullable|numeric|min:0|max:100',
        ]);

        if ($this->isManager($request->user())) {
            abort_unless(isset($validated['employee_id']), 422, 'An employee owner is required.');
        } else {
            $validated['employee_id'] = $this->employeeId($request->user());
        }

        $validated['manager_id'] = Auth::id();
        $validated['created_by'] = Auth::id();
        $validated['status'] = $validated['status'] ?? 'draft';

        $goal = Goal::create($validated);
        $goal->load('employee.user');

        if ($goal->employee?->user) {
            app(NotificationService::class)->forEmployee(
                $goal->employee,
                'goal_assigned',
                'New goal assigned',
                "You have been assigned a new goal: {$goal->title}",
                ['goal_id' => $goal->id, 'employee_id' => $goal->employee_id]
            );
        }

        return response()->json($this->loadGoal($goal), 201);
    }

    public function show(Request $request, Goal $goal)
    {
        abort_unless($this->canAccess($request->user(), $goal), 403, 'You do not have access to this goal.');

        return response()->json($this->loadGoal($goal));
    }

    public function update(Request $request, Goal $goal)
    {
        $user = $request->user();
        $isManager = $this->isManager($user);
        $employeeId = $isManager ? null : $this->employeeId($user);
        abort_unless($isManager || $goal->employee_id === $employeeId, 403, 'You cannot edit this goal.');

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'employee_id' => 'sometimes|exists:employees,id',
            'status' => 'nullable|string|in:draft,active,completed,cancelled',
            'due_date' => 'nullable|date',
            'weight' => 'nullable|numeric|min:0|max:100',
        ]);

        if (! $isManager) {
            unset($validated['employee_id'], $validated['status']);
        }

        $goal->update($validated);

        return response()->json($this->loadGoal($goal->fresh()));
    }

    public function destroy(Request $request, Goal $goal)
    {
        $this->requireManagerOrHigher($request);
        $goal->delete();

        return response()->json(['message' => 'Goal deleted successfully.']);
    }

    public function addUpdate(Request $request, Goal $goal)
    {
        $user = $request->user();
        abort_unless($this->canAccess($user, $goal), 403, 'You cannot update this goal.');

        $validated = $request->validate([
            'employee_id' => 'nullable|exists:employees,id',
            'progress_percent' => 'required|numeric|min:0|max:100',
            'note' => 'nullable|string|max:2000',
        ]);

        $validated['employee_id'] = $this->isManager($user)
            ? ($validated['employee_id'] ?? $goal->employee_id)
            : $this->employeeId($user);

        $update = $goal->updates()->create($validated);
        $progress = (float) $validated['progress_percent'];

        if ($progress >= 100) {
            $goal->update(['status' => 'completed']);
        } elseif ($goal->status === 'completed') {
            $goal->update(['status' => 'active']);
        }

        return response()->json($update->load('employee.user'), 201);
    }

    private function visibleQuery(User $user): Builder
    {
        $query = Goal::query();
        if ($this->isManager($user)) {
            return $query;
        }

        $employeeId = $this->employeeId($user);

        return $query->where(function (Builder $visibility) use ($employeeId) {
            $visibility->where('employee_id', $employeeId)
                ->orWhereHas('assignees', fn (Builder $assignees) => $assignees->where('employee_id', $employeeId));
        });
    }

    private function applyFilters(Builder $query, Request $request): Builder
    {
        if ($request->filled('employee_id')) {
            $query->where('employee_id', $request->integer('employee_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
        if ($request->filled('search')) {
            $search = '%'.strtolower(trim((string) $request->string('search'))).'%';
            $query->where(function (Builder $searchQuery) use ($search) {
                $searchQuery->whereRaw('LOWER(title) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$search]);
            });
        }

        match ((string) $request->input('urgency')) {
            'low' => $query->where('weight', '<', 34),
            'medium' => $query->whereBetween('weight', [34, 66]),
            'high' => $query->where('weight', '>', 66),
            default => null,
        };

        match ((string) $request->input('deadline')) {
            'overdue' => $query->whereDate('due_date', '<', today())->whereNotIn('status', ['completed', 'cancelled']),
            'due_soon' => $query->whereBetween('due_date', [today(), today()->addDays(7)])->whereNotIn('status', ['completed', 'cancelled']),
            'no_due_date' => $query->whereNull('due_date'),
            default => null,
        };

        return $query;
    }

    private function canAccess(User $user, Goal $goal): bool
    {
        if ($this->isManager($user)) {
            return true;
        }

        $employeeId = $this->employeeId($user);

        return $goal->employee_id === $employeeId
            || $goal->assignees()->where('employee_id', $employeeId)->exists();
    }

    private function employeeId(User $user): int
    {
        $employeeId = $user->employee?->id;
        abort_unless($employeeId, 403, 'No employee profile is linked to this account.');

        return $employeeId;
    }

    private function isManager(User $user): bool
    {
        return $user->hasAnyRole(['Manager', 'HR Admin', 'System Admin']);
    }

    private function loadGoal(Goal $goal): Goal
    {
        return $goal->load([
            'employee.user.roles',
            'manager',
            'assignees.employee.user',
            'updates' => fn ($updates) => $updates->with('employee.user')->oldest(),
        ]);
    }
}
