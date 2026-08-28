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
            try {
                $this->clearApiCache();
            } catch (\Throwable $e) {
                // Cache clearing is non-essential — don't break mutations
            }
            return $next($request);
        }

        // Build a cache key from the full URL + cache version
        $cacheKey = null;
        try {
            $version = Cache::get('api:cache_version', 0);
            // Key must include the user: responses differ per role/visibility,
            // and a URL-only key would leak one user's data to another.
            $userId = $request->user()?->id ?? 'guest';
            $cacheKey = 'api:' . $version . ':u' . $userId . ':' . md5($request->fullUrl());

            $cached = Cache::get($cacheKey);
            if ($cached) {
                return response()->json($cached);
            }
        } catch (\Throwable $e) {
            // Cache read failed (driver misconfigured, connection issue,
            // etc.) — proceed without cache. The response will still be
            // served from the actual database query.
            $cacheKey = null;
        }

        $response = $next($request);

        // Only cache successful JSON responses
        if ($cacheKey && $response->getStatusCode() === 200) {
            try {
                $content = $response->getContent();
                $data = json_decode($content, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    Cache::put($cacheKey, $data, $ttl);
                }
            } catch (\Throwable $e) {
                // Cache write failed — ignore; response is still returned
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
