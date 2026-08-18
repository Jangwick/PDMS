<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Caches GET API list responses to avoid redundant database
 * queries when multiple concurrent requests arrive at once.
 *
 * This is especially important because `php artisan serve` is
 * single-threaded — concurrent requests queue up sequentially.
 * With caching, only the first request hits the database;
 * subsequent requests are served from cache instantly.
 *
 * For non-GET requests, clears all cached API responses to
 * ensure stale data is never served after a mutation.
 */
class CacheApiResponse
{
    public function handle(Request $request, Closure $next, int $ttl = 60): Response
    {
        // Non-GET requests: clear all API cache, then proceed
        if ($request->method() !== 'GET') {
            $this->clearApiCache();
            return $next($request);
        }

        // Build a cache key from the full URL + cache version
        $version = Cache::get('api:cache_version', 0);
        $cacheKey = 'api:' . $version . ':' . md5($request->fullUrl());

        $cached = Cache::get($cacheKey);
        if ($cached) {
            return response()->json($cached);
        }

        $response = $next($request);

        // Only cache successful JSON responses
        if ($response->getStatusCode() === 200) {
            $content = $response->getContent();
            $data = json_decode($content, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                Cache::put($cacheKey, $data, $ttl);
            }
        }

        return $response;
    }

    /**
     * Clear all cached API responses.
     * Uses a cache tag prefix so we only clear API cache.
     */
    protected function clearApiCache(): void
    {
        // Use a simple approach: increment a cache version key
        // that's included in all cache keys. This invalidates
        // all existing cached responses without needing to
        // enumerate all cache keys.
        Cache::increment('api:cache_version');
    }
}
