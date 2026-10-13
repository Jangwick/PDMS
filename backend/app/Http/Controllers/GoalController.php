<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesArchive;
use App\Models\Employee;
use App\Models\Goal;
use App\Models\GoalTask;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GoalController extends Controller
{
    use HandlesArchive;

    protected string $archiveModel = Goal::class;

    public function index(Request $request)
    {
        $visibleGoals = $this->visibleQuery($request->user())
            ->whereHas('employee')
            ->whereHas('manager');
        $statusCounts = (clone $visibleGoals)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $overdue = (clone $visibleGoals)
            ->whereDate('due_date', '<', today())
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->count();

        $query = $this->applyArchivedFilter($this->applyFilters(clone $visibleGoals, $request), $request)
            ->with([
                'employee.user',
                'manager',
                'assignees.employee.user',
                'tasks',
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
            // The other employees involved in the goal, and the tasks it is broken into.
            'assignee_ids' => 'sometimes|array',
            'assignee_ids.*' => 'integer|distinct|exists:employees,id',
            'tasks' => 'sometimes|array|max:50',
            'tasks.*.id' => 'nullable|integer',
            'tasks.*.title' => 'required|string|max:255',
            'tasks.*.employee_id' => 'nullable|integer|exists:employees,id',
        ]);

        // Goals are set by HR and managers — an employee only tracks progress
        // on the goals assigned to them.
        abort_unless($this->isManager($request->user()), 403, 'Only HR or managers can create goals.');
        abort_unless(isset($validated['employee_id']), 422, 'An employee owner is required.');

        $validated['manager_id'] = Auth::id();
        $validated['created_by'] = Auth::id();
        $validated['status'] = $validated['status'] ?? 'draft';

        $goal = Goal::create(collect($validated)->except(['assignee_ids', 'tasks'])->all());
        $this->syncPeopleAndTasks($request, $goal, $validated);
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
            // The other employees involved in the goal, and the tasks it is broken into.
            'assignee_ids' => 'sometimes|array',
            'assignee_ids.*' => 'integer|distinct|exists:employees,id',
            'tasks' => 'sometimes|array|max:50',
            'tasks.*.id' => 'nullable|integer',
            'tasks.*.title' => 'required|string|max:255',
            'tasks.*.employee_id' => 'nullable|integer|exists:employees,id',
        ]);

        if (! $isManager) {
            unset($validated['employee_id'], $validated['status']);
        }

        $goal->update(collect($validated)->except(['assignee_ids', 'tasks'])->all());
        $this->syncPeopleAndTasks($request, $goal, $validated);

        return response()->json($this->loadGoal($goal->fresh()));
    }

    public function addUpdate(Request $request, Goal $goal)
    {
        $user = $request->user();
        abort_unless($this->canAccess($user, $goal), 403, 'You cannot update this goal.');
        abort_if($goal->tasks()->exists(), 422, 'The progress of this goal follows its tasks. Mark the tasks as done instead.');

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

    /**
     * Tick a task off, or back on. Admins and the goal's owner may tick any task;
     * an involved employee only the tasks given to them.
     */
    public function updateTask(Request $request, Goal $goal, GoalTask $task)
    {
        abort_unless($task->goal_id === $goal->id, 404);

        $user = $request->user();
        $isManager = $this->isManager($user);
        $employeeId = $isManager ? (int) $user->employee?->id : $this->employeeId($user);
        abort_unless(
            $isManager || $goal->employee_id === $employeeId || $task->employee_id === $employeeId,
            403,
            'This task is assigned to someone else.'
        );
        abort_if($goal->status === 'cancelled', 422, 'This goal is cancelled.');

        $done = $request->validate(['is_done' => 'required|boolean'])['is_done'];
        $task->update(['is_done' => $done, 'done_at' => $done ? now() : null, 'done_by' => $done ? $user->id : null]);

        $this->progressFromTasks($goal, $employeeId ?: $goal->employee_id, ($done ? 'Task done: ' : 'Task reopened: ').$task->title);

        return response()->json($this->loadGoal($goal->fresh()));
    }

    /**
     * Apply the involved employees and the tasks sent with a goal. Both are whole lists:
     * what is not in them any more is removed.
     */
    private function syncPeopleAndTasks(Request $request, Goal $goal, array $validated): void
    {
        if (array_key_exists('assignee_ids', $validated)) {
            // The owner is not "also involved" in their own goal.
            $ids = collect($validated['assignee_ids'])->map(fn ($id) => (int) $id)->reject(fn (int $id) => $id === (int) $goal->employee_id)->unique();
            $current = $goal->assignees()->pluck('employee_id');

            $goal->assignees()->whereNotIn('employee_id', $ids)->delete();
            foreach ($ids->diff($current) as $employeeId) {
                $assignee = $goal->assignees()->create(['employee_id' => $employeeId]);
                app(NotificationService::class)->forEmployee(
                    $assignee->employee,
                    'goal_assigned',
                    'Added to a goal',
                    "You are now involved in the goal: {$goal->title}",
                    ['goal_id' => $goal->id, 'employee_id' => $employeeId]
                );
            }
        }

        // A task can only be given to someone on the goal; anyone else falls back to the owner.
        $people = $goal->assignees()->pluck('employee_id');
        $goal->tasks()->whereNotNull('employee_id')->whereNotIn('employee_id', $people)->update(['employee_id' => null]);

        if (array_key_exists('tasks', $validated)) {
            $kept = [];
            foreach ($validated['tasks'] as $row) {
                $assignedTo = $people->contains((int) ($row['employee_id'] ?? 0)) ? (int) $row['employee_id'] : null;
                $task = $goal->tasks()->whereKey($row['id'] ?? 0)->first();

                if ($task) {
                    $task->update(['title' => $row['title'], 'employee_id' => $assignedTo]);
                } else {
                    $task = $goal->tasks()->create(['title' => $row['title'], 'employee_id' => $assignedTo]);
                }
                $kept[] = $task->id;
            }
            $goal->tasks()->whereNotIn('id', $kept)->delete();

            $this->progressFromTasks($goal, (int) $request->user()->employee?->id ?: $goal->employee_id, 'Tasks changed');
        }
    }

    /**
     * A goal with tasks is as far along as its tasks: the share that is done, recorded as a
     * progress update so the history, the status and the KPIs fed by goals all follow.
     */
    private function progressFromTasks(Goal $goal, int $employeeId, string $note): void
    {
        $tasks = $goal->tasks()->get();
        if ($tasks->isEmpty()) {
            return;
        }

        $progress = round($tasks->where('is_done', true)->count() / $tasks->count() * 100, 2);
        $latest = $goal->updates()->latest('id')->value('progress_percent');
        if ($latest !== null && (float) $latest === $progress) {
            return;
        }
        // A goal that has not started yet does not need a "0%" entry.
        if ($latest === null && $progress === 0.0) {
            return;
        }

        $goal->updates()->create(['employee_id' => $employeeId, 'progress_percent' => $progress, 'note' => $note]);

        if ($progress >= 100) {
            $goal->update(['status' => 'completed']);
        } elseif ($goal->status === 'completed') {
            $goal->update(['status' => 'active']);
        }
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
        return $user->hasAnyRole(['Admin']);
    }

    private function loadGoal(Goal $goal): Goal
    {
        return $goal->load([
            'employee.user.roles',
            'manager',
            'assignees.employee.user',
            'tasks.employee.user',
            'updates' => fn ($updates) => $updates->with('employee.user')->oldest(),
        ]);
    }
}
