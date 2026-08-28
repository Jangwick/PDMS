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

    protected function requireSystemAdmin(Request $request): void
    {
        $user = $request->user() ?? Auth::user();

        if (! $user || ! $user->hasRole('Admin')) {
            abort(403, 'This action requires a system admin role.');
        }
    }
}
