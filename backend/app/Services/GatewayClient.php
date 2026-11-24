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

        $token = $this->login(config('services.gateway.email'), config('services.gateway.password'));
        if ($token === null) {
            throw new RuntimeException('The gateway refused the PDMS service account. Check PDMS_GATEWAY_EMAIL and PDMS_GATEWAY_PASSWORD.');
        }

        Cache::put(self::TOKEN_KEY, $token, $this->secondsLeft($token));

        return $token;
    }

    private function login(string $email, string $password): ?string
    {
        $response = $this->http()->post('/auth/login', ['email' => $email, 'password' => $password]);

        if (! $response->successful()) {
            return null;
        }

        $body = $response->json();
        foreach (['data.token', 'token', 'data.accessToken', 'accessToken', 'data.access_token', 'access_token'] as $key) {
            if (is_string($token = data_get($body, $key)) && $token !== '') {
                return $token;
            }
        }

        return null;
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
