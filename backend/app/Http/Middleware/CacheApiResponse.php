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
     * Clear all cached API responses by incrementing the cache version.
     */
    protected function clearApiCache(): void
    {
        Cache::increment('api:cache_version');
    }
}
