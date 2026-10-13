<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

abstract class Controller
{
    /**
     * Abort unless the authenticated user is an Admin.
     */
    protected function requireManagerOrHigher(Request $request): void
    {
        $user = $request->user() ?? Auth::user();

        if (! $user || ! $user->hasAnyRole(['Admin'])) {
            abort(403, 'This action requires a manager, HR admin or system admin role.');
        }
    }

    protected function isAdmin(Request $request): bool
    {
        return (bool) ($request->user() ?? Auth::user())?->hasAnyRole(['Admin']);
    }

    /**
     * A Trainer sees and edits only their own assignments. An Admin keeps the
     * full view even when they also carry the Trainer role.
     */
    protected function isTrainer(Request $request): bool
    {
        $user = $request->user() ?? Auth::user();

        return (bool) ($user && $user->hasRole('Trainer') && ! $user->hasRole('Admin'));
    }

    /**
     * Abort unless the caller is an Admin or the Trainer the row is assigned to.
     */
    protected function requireAdminOrAssignedTrainer(Request $request, ?int $trainerId): void
    {
        abort_unless(
            $this->isAdmin($request)
                || ($this->isTrainer($request) && (int) $trainerId === (int) ($request->user() ?? Auth::user())?->id),
            403,
            'You can only manage trainings and courses assigned to you.'
        );
    }

    /**
     * The caller's own employee id. An account with no employee profile gets 0, which matches no row.
     */
    protected function ownEmployeeId(Request $request): int
    {
        return (int) ($request->user() ?? Auth::user())?->employee?->id;
    }

    /**
     * Abort unless the caller is an Admin or the record belongs to their own employee profile.
     */
    protected function requireAdminOrOwner(Request $request, ?int $employeeId): void
    {
        abort_unless(
            $this->isAdmin($request) || ($employeeId && $employeeId === $this->ownEmployeeId($request)),
            403,
            'You can only access your own records.'
        );
    }

    /**
     * Eager-load constraint for personal records: everything for an Admin, only the caller's own rows otherwise.
     */
    protected function ownRows(Request $request): \Closure
    {
        return function ($query) use ($request) {
            if (! $this->isAdmin($request)) {
                $query->where('employee_id', $this->ownEmployeeId($request));
            }
        };
    }

    /**
     * Eager-load constraint for attendance rows: a Trainer sees every attendee
     * of their sessions (they mark attendance); other non-admins only their own row.
     * Safe only where a Trainer is already scoped to their own sessions.
     */
    protected function attendanceRows(Request $request): \Closure
    {
        return function ($query) use ($request) {
            if (! $this->isAdmin($request) && ! $this->isTrainer($request)) {
                $query->where('employee_id', $this->ownEmployeeId($request));
            }
        };
    }

    protected function requireSystemAdmin(Request $request): void
    {
        $user = $request->user() ?? Auth::user();

        if (! $user || ! $user->hasRole('Admin')) {
            abort(403, 'This action requires a system admin role.');
        }
    }
}
