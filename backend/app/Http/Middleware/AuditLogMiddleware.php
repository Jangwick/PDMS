<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use App\Support\AuditContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuditLogMiddleware
{
    private const REDACT = ['password', 'password_confirmation', 'current_password', 'token', 'api_token', 'sanctum'];
    private const EXCLUDED_PATHS = ['login', 'register', 'logout', 'audit-logs', 'up', 'health'];

    public function handle(Request $request, Closure $next): Response
    {
        AuditContext::set($request);

        try {
            return $next($request);
        } catch (\Throwable $exception) {
            if (! $this->shouldSkip($request->path())) {
                try {
                    $this->recordRequest($request, null, 'failure', $exception->getMessage());
                } catch (\Throwable $auditException) {
                    logger()->error('Audit log write failed: '.$auditException->getMessage());
                }
            }
            AuditContext::clear();
            throw $exception;
        }
    }

    /**
     * Runs after the response has been sent to the client, so the audit
     * INSERT (a remote-DB write) never adds latency to the request itself.
     */
    public function terminate(Request $request, Response $response): void
    {
        // handle() never runs when something earlier ends the request (a 404 from route
        // model binding, an expired token, a throttle), but terminate() still does.
        AuditContext::set($request);

        if ($this->shouldSkip($request->path())) {
            AuditContext::clear();

            return;
        }

        try {
            $status = $response->isSuccessful() || $response->isRedirection() ? 'success' : 'failure';

            if ($request->isMethodSafe()) {
                $this->recordRead($request, $response, $status);
            } elseif ($status === 'failure') {
                $this->recordFailedMutation($request, $response);
            }
        } catch (\Throwable $auditException) {
            // Audit logging is non-essential — don't let DB issues
            // (missing columns, connection failures, etc.) break anything.
            logger()->error('Audit log write failed: '.$auditException->getMessage());
        } finally {
            AuditContext::clear();
        }
    }

    private function shouldSkip(string $path): bool
    {
        foreach (self::EXCLUDED_PATHS as $excluded) {
            if (str_contains($path, $excluded)) {
                return true;
            }
        }

        return false;
    }

    private function recordRead(Request $request, Response $response, string $status): void
    {
        $entity = $this->resolveEntity($request);

        AuditLog::create([
            'user_id' => AuditContext::getUserId(),
            'action' => $request->route()?->getName() ?? $request->method().' '.$request->path(),
            'entity_type' => $entity['type'],
            'entity_id' => $entity['id'],
            'old_values' => null,
            'new_values' => null,
            'ip_address' => AuditContext::getIp(),
            'user_agent' => AuditContext::getUserAgent(),
            'status' => $status,
            'method' => AuditContext::getMethod(),
            'description' => $this->describe($request, 'viewed'),
            'metadata' => [
                'query' => $this->redact($request->query()),
                'status_code' => $response->getStatusCode(),
            ],
        ]);
    }

    private function recordFailedMutation(Request $request, Response $response): void
    {
        $entity = $this->resolveEntity($request);
        $content = json_decode($response->getContent(), true);
        $message = is_array($content) ? ($content['message'] ?? 'Request failed') : 'Request failed';

        AuditLog::create([
            'user_id' => AuditContext::getUserId(),
            'action' => $request->route()?->getName() ?? $request->method().' '.$request->path(),
            'entity_type' => $entity['type'],
            'entity_id' => $entity['id'],
            'old_values' => null,
            'new_values' => $this->redact($request->except(self::REDACT)),
            'ip_address' => AuditContext::getIp(),
            'user_agent' => AuditContext::getUserAgent(),
            'status' => 'failure',
            'method' => AuditContext::getMethod(),
            'description' => 'Failed '.$this->actionName($request).': '.$message,
            'metadata' => [
                'status_code' => $response->getStatusCode(),
            ],
        ]);
    }

    private function recordRequest(Request $request, ?Response $response, string $status, string $description): void
    {
        $entity = $this->resolveEntity($request);

        AuditLog::create([
            'user_id' => AuditContext::getUserId(),
            'action' => $request->route()?->getName() ?? $request->method().' '.$request->path(),
            'entity_type' => $entity['type'],
            'entity_id' => $entity['id'],
            'old_values' => null,
            'new_values' => null,
            'ip_address' => AuditContext::getIp(),
            'user_agent' => AuditContext::getUserAgent(),
            'status' => $status,
            'method' => AuditContext::getMethod(),
            'description' => $description,
            'metadata' => [
                'status_code' => $response?->getStatusCode(),
            ],
        ]);
    }

    private function resolveEntity(Request $request): array
    {
        $parameters = $request->route()?->parameters() ?? [];

        foreach ($parameters as $value) {
            if ($value instanceof \Illuminate\Database\Eloquent\Model) {
                return ['type' => $value->getTable(), 'id' => $value->getKey()];
            }

            if (is_numeric($value)) {
                return ['type' => $this->inferTypeFromRoute($request), 'id' => (int) $value];
            }
        }

        return ['type' => $this->inferTypeFromRoute($request), 'id' => null];
    }

    private function inferTypeFromRoute(Request $request): string
    {
        $routeName = $request->route()?->getName();
        if ($routeName) {
            $parts = explode('.', $routeName);
            return $parts[0] ?? 'unknown';
        }

        $path = $request->path();
        $segments = explode('/', $path);

        return $segments[1] ?? 'unknown';
    }

    private function actionName(Request $request): string
    {
        return match ($request->method()) {
            'POST' => 'create',
            'PUT', 'PATCH' => 'update',
            'DELETE' => 'delete',
            default => 'request',
        };
    }

    private function describe(Request $request, string $verb): string
    {
        $type = ucfirst($this->inferTypeFromRoute($request));

        if ($type === 'Unknown') {
            return ucfirst($verb).' '.$request->path();
        }

        $parameters = $request->route()?->parameters() ?? [];
        foreach ($parameters as $value) {
            if ($value instanceof \Illuminate\Database\Eloquent\Model || is_numeric($value)) {
                $id = is_numeric($value) ? $value : $value->getKey();
                return ucfirst($verb).' '.$type.' #'.$id;
            }
        }

        return ucfirst($verb).' '.$type.' list';
    }

    private function redact(array $data): array
    {
        foreach (self::REDACT as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = '[REDACTED]';
            }
        }

        return $data;
    }
}
