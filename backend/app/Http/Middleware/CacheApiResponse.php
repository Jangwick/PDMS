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
 * Attached to individual GET routes only. Writes invalidate the
 * cache through FlushApiCacheOnWrite, which runs on the whole API.
 */
class CacheApiResponse
{
    public function handle(Request $request, Closure $next, int $ttl = 60): Response
    {
        if (! $request->isMethod('GET')) {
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
     * Invalidate every cached API response by moving to a new cache version.
     */
    public static function flush(): void
    {
        // Not Cache::increment(): the database store ignores an increment of a key that does not exist yet.
        Cache::forever('api:cache_version', (int) Cache::get('api:cache_version', 0) + 1);
    }
}
