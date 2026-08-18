<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Compresses HTTP responses with gzip when the client supports it
 * and the response is large enough to benefit from compression.
 *
 * This significantly reduces payload size for JSON API responses,
 * which is especially important when the database is remote
 * (Neon PostgreSQL) and network latency is high.
 */
class CompressResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Only compress if zlib is available and client accepts gzip
        if (!extension_loaded('zlib') || !$this->clientAcceptsGzip($request)) {
            return $response;
        }

        // Skip if already encoded
        if ($response->headers->get('Content-Encoding')) {
            return $response;
        }

        // Only compress JSON, HTML, XML, and text responses
        $contentType = $response->headers->get('Content-Type', '');
        if (!$this->isCompressible($contentType)) {
            return $response;
        }

        $content = $response->getContent();
        if ($content === false || strlen($content) < 1024) {
            return $response;
        }

        $compressed = gzencode($content, 4);
        if ($compressed === false) {
            return $response;
        }

        $response->setContent($compressed);
        $response->headers->set('Content-Encoding', 'gzip');
        $response->headers->set('Content-Length', strlen($compressed));
        $response->headers->set('Vary', 'Accept-Encoding');

        return $response;
    }

    protected function clientAcceptsGzip(Request $request): bool
    {
        $acceptEncoding = $request->headers->get('Accept-Encoding', '');
        return str_contains($acceptEncoding, 'gzip');
    }

    protected function isCompressible(string $contentType): bool
    {
        $compressibleTypes = ['application/json', 'text/html', 'text/plain', 'application/xml', 'text/xml'];
        foreach ($compressibleTypes as $type) {
            if (str_starts_with($contentType, $type)) {
                return true;
            }
        }
        return false;
    }
}
