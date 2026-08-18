<?php

namespace App\Http\Middleware;

use App\Jobs\RecordAuditLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuditLogMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethodSafe()) {
            return $response;
        }

        $user = $request->user();

        $sensitiveActions = ['login', 'logout', 'register', 'create', 'update', 'delete', 'destroy', 'store'];
        $action = $request->route()?->getName() ?? $request->path();

        if (in_array(strtolower($request->method()), ['post', 'put', 'patch', 'delete'])) {
            // Dispatch audit log write as a queued job to avoid blocking
            // the HTTP response with a remote Neon DB write.
            RecordAuditLog::dispatch([
                'user_id' => $user?->id,
                'action' => $action,
                'entity_type' => $request->path(),
                'entity_id' => null,
                'old_values' => $request->isMethod('put', 'patch') ? [] : null,
                'new_values' => $request->except(['password', 'password_confirmation']),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }

        return $response;
    }
}
