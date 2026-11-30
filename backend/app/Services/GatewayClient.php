<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * The cluster's central gateway (https://api.archonnellincorporated.com/api/v1).
 * It has no static API key: PDMS signs in with its service account
 * (POST /auth/login) and sends the JWT it gets back; the token is cached until
 * shortly before it expires and renewed once when a call answers 401.
 * Responses come wrapped as {"success": true, "data": ...}.
 */
class GatewayClient
{
    private const TOKEN_KEY = 'gateway:token';

    public function configured(): bool
    {
        return filled(config('services.gateway.url'))
            && filled(config('services.gateway.email'))
            && filled(config('services.gateway.password'));
    }

    /** Every row of a list endpoint, following the gateway's pagination when it reports one. */
    public function list(string $path, array $query = []): array
    {
        $rows = [];
        $page = 1;

        do {
            $body = $this->call('get', $path, [...$query, 'page' => $page, 'limit' => 500])->json();
            $data = data_get($body, 'data', []);
            $data = is_array($data) && array_is_list($data) ? $data : (data_get($data, 'items') ?? data_get($data, 'rows') ?? []);
            array_push($rows, ...$data);

            $last = (int) (data_get($body, 'pagination.totalPages') ?? data_get($body, 'meta.last_page') ?? data_get($body, 'pagination.pages') ?? 1);
        } while ($data !== [] && ++$page <= min($last, 50));

        return $rows;
    }

    /** POST with the service token; returns the response's data. */
    public function post(string $path, array $body): array
    {
        return (array) data_get($this->call('post', $path, $body)->json(), 'data', []);
    }

    /**
     * A public endpoint (the docs mark it without a lock), so no service account is needed:
     * GET /hrms/jobs, POST /hrms/applicants. Returns the response's data.
     */
    public function publicCall(string $method, string $path, array $data = []): array
    {
        $response = $this->http()->{$method}($path, $data);

        if ($response->failed()) {
            $body = (array) $response->json();
            $issues = collect((array) data_get($body, 'error.issues', []))
                ->map(fn ($issue) => data_get($issue, 'field').': '.data_get($issue, 'message'))->implode('; ');
            $message = data_get($body, 'error.message') ?? data_get($body, 'message') ?? $response->reason();

            throw new RuntimeException("Gateway answered {$response->status()}: ".rtrim((string) $message, '.').($issues !== '' ? " ({$issues})" : ''));
        }

        return (array) data_get($response->json(), 'data', []);
    }

    /**
     * Sign in as someone with their gateway email and password and return their
     * profile (GET /auth/me, which includes the linked employee record), or null
     * when the gateway refuses them or cannot be reached.
     */
    public function profileFor(string $email, string $password): ?array
    {
        try {
            $token = $this->login($email, $password);

            if ($token === null) {
                return null;
            }

            $profile = $this->http()->withToken($token)->get('/auth/me');

            return $profile->successful() ? (array) $profile->json() : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * True only when the /auth/me profile is the account of that HR1 employee:
     * its email is the PDMS email and its linked employee id, read from the
     * fields the gateway sets for employee accounts only, is that employee.
     */
    public static function profileIsEmployee(array $profile, string $email, string $gatewayEmployeeId): bool
    {
        $profileEmail = data_get($profile, 'data.email') ?? data_get($profile, 'data.user.email') ?? data_get($profile, 'email');
        if (! is_string($profileEmail) || strcasecmp($profileEmail, $email) !== 0) {
            return false;
        }

        foreach (['data.employee.id', 'data.employee_id', 'data.employeeId', 'data.user.employee_id', 'data.user.employeeId', 'employee.id', 'employee_id'] as $key) {
            $value = data_get($profile, $key);
            if (is_scalar($value) && (string) $value !== '') {
                return hash_equals($gatewayEmployeeId, (string) $value);
            }
        }

        return false;
    }

    private function call(string $method, string $path, array $data, bool $retried = false): Response
    {
        if (! $this->configured()) {
            throw new RuntimeException('The gateway account is not set (PDMS_GATEWAY_EMAIL / PDMS_GATEWAY_PASSWORD).');
        }

        $response = $this->http()->withToken($this->token())->{$method}($path, $data);

        if ($response->status() === 401 && ! $retried) {
            Cache::forget(self::TOKEN_KEY);

            return $this->call($method, $path, $data, true);
        }

        if ($response->failed()) {
            $message = data_get($response->json(), 'error.message') ?? data_get($response->json(), 'message') ?? $response->reason();

            throw new RuntimeException("Gateway {$method} {$path} answered {$response->status()}: {$message}");
        }

        return $response;
    }

    private function token(): string
    {
        $cached = Cache::get(self::TOKEN_KEY);
        if ($cached) {
            return $cached;
        }

        $password = (string) config('services.gateway.password');
        // The gateway rejects anything but a plain address (400 "Invalid email address"),
        // so quotes or spaces pasted around the value are dropped first.
        $email = self::account();
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('PDMS_GATEWAY_EMAIL is not an email address ('.self::describe($email).'). Set it to the email the gateway account signs in with, e.g. name@archonnell.com.');
        }

        $token = $this->login($email, $password);
        if ($token === null) {
            // Says why, never what: the status and message the gateway gave, and whether the
            // stored password has the stray spaces or quotes a copy-paste often leaves.
            $hint = preg_match('/^[\s"\']|[\s"\']$/', $password) ? ' The stored password starts or ends with a space or quote; re-enter it without them.' : '';

            throw new RuntimeException('The gateway did not sign in the PDMS service account: '.$this->lastLoginError.'. Check PDMS_GATEWAY_EMAIL and PDMS_GATEWAY_PASSWORD.'.$hint);
        }

        Cache::put(self::TOKEN_KEY, $token, $this->secondsLeft($token));

        return $token;
    }

    private string $lastLoginError = '';

    private function login(string $email, string $password): ?string
    {
        $response = $this->http()->post('/auth/login', ['email' => $email, 'password' => $password]);
        $body = (array) $response->json();

        if (! $response->successful()) {
            $message = data_get($body, 'error.message') ?? data_get($body, 'message') ?? data_get($body, 'error') ?? $response->reason();
            $issues = collect((array) data_get($body, 'error.issues', []))
                ->map(fn ($issue) => data_get($issue, 'field').': '.data_get($issue, 'message'))->implode('; ');
            $this->lastLoginError = "it answered {$response->status()} ".rtrim(is_string($message) ? $message : json_encode($message), '.')
                .($issues !== '' ? " ({$issues})" : '');

            return null;
        }

        foreach (['data.token', 'token', 'data.accessToken', 'accessToken', 'data.access_token', 'access_token', 'data.jwt', 'jwt', 'data.session.token', 'data.tokens.accessToken', 'data.tokens.access_token'] as $key) {
            if (is_string($token = data_get($body, $key)) && $token !== '') {
                return $token;
            }
        }

        // Some gateways set the JWT only as a cookie.
        $cookies = [];
        foreach ($response->headers()['Set-Cookie'] ?? $response->headers()['set-cookie'] ?? [] as $line) {
            [$name, $value] = array_pad(explode('=', trim(explode(';', $line, 2)[0]), 2), 2, '');
            $cookies[] = $name;
            if (preg_match('/^(token|jwt|access_?token|auth_?token)$/i', $name) && $value !== '') {
                return urldecode($value);
            }
        }

        $this->lastLoginError = 'it accepted the sign-in but sent no token (response fields: '
            .implode(', ', array_keys(Arr::dot($body))).'; cookies: '.(implode(', ', $cookies) ?: 'none').')';

        return null;
    }

    /** What is wrong with a stored email, shown masked to the Admin (j***@gmail.com). */
    /**
     * The sign-in email PDMS uses on the gateway, as stored (quotes and spaces around it dropped).
     * It is an account name, not a secret, so Admins see it in full; only the password stays hidden.
     */
    public static function account(): string
    {
        return trim((string) config('services.gateway.email'), " \t\n\r\0\x0B\"'");
    }

    /** What is wrong with a stored sign-in email, in full so the Admin sees exactly what Vercel holds. */
    private static function describe(string $value): string
    {
        if ($value === '') {
            return 'it is empty';
        }
        if (! str_contains($value, '@')) {
            // "namedomain.com": a dot but no @ is an email whose @ was dropped while it was typed into the hidden prompt.
            return "it reads \"{$value}\", which has no @"
                .(str_contains($value, '.')
                    ? '. It looks like an email whose @ was lost while typing it in; set it with --value instead of the prompt'
                    : ', so it is a username, not the email the gateway account signs in with');
        }

        return "it reads \"{$value}\"".(preg_match('/\s/', $value) ? ', with a space inside' : '');
    }

    /** Cache lifetime from the JWT's exp claim, a minute early; 30 minutes when it has none. */
    private function secondsLeft(string $token): int
    {
        $payload = json_decode(base64_decode(strtr(explode('.', $token)[1] ?? '', '-_', '+/')), true);
        $exp = is_array($payload) ? ($payload['exp'] ?? null) : null;

        return is_numeric($exp) ? max(60, (int) $exp - time() - 60) : 1800;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(config('services.gateway.url'))->acceptJson()->asJson()->timeout(30)->connectTimeout(10);
    }
}
