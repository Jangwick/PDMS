<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Invalidates the cached list responses (see CacheApiResponse) after every
 * API request that can change data, so the next read is never stale.
 *
 * Runs on the whole API group: cache.api is only attached to GET routes, so
 * it never sees the writes.
 */
class FlushApiCacheOnWrite
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethodSafe()) {
            // After the write, not before it: a read racing the write must not re-cache the old rows.
            // ponytail: one version for the whole API, so any write empties every list.
            // Use cache tags per resource if the hit rate ever matters.
            rescue(fn () => CacheApiResponse::flush(), report: false);
        }

        return $response;
    }
}
