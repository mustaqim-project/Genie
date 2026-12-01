<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OptimizeHttpResponse
{
    /**
     * Compress eligible buffered responses with gzip and attach an explicit Content-Length header
     * so Windows php -S / reverse proxies never silently truncate chunked/unbuffered HTML bodies.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (
            $response instanceof StreamedResponse ||
            $response instanceof BinaryFileResponse ||
            $request->isMethod('HEAD') ||
            in_array($response->getStatusCode(), [204, 304], true) ||
            $response->headers->has('Content-Encoding')
        ) {
            return $response;
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
        if (str_contains($contentType, 'text/event-stream')) {
            return $response;
        }

        $content = $response->getContent();
        if (!is_string($content) || $content === '') {
            return $response;
        }

        $isCompressible =
            $contentType === '' ||
            str_starts_with($contentType, 'text/') ||
            str_contains($contentType, 'application/json') ||
            str_contains($contentType, 'application/javascript') ||
            str_contains($contentType, 'application/xml') ||
            str_contains($contentType, 'image/svg+xml');

        $acceptEncoding = strtolower((string) $request->headers->get('Accept-Encoding', ''));

        if (
            strlen($content) >= 1024 &&
            $isCompressible &&
            function_exists('gzencode') &&
            !ini_get('zlib.output_compression') &&
            str_contains($acceptEncoding, 'gzip')
        ) {
            $compressed = @gzencode($content, 6);
            if (is_string($compressed) && $compressed !== '') {
                $response->setContent($compressed);
                $response->headers->set('Content-Encoding', 'gzip');

                $existingVary = array_filter(array_map('trim', explode(',', (string) $response->headers->get('Vary', ''))));
                if (!in_array('Accept-Encoding', $existingVary, true)) {
                    $existingVary[] = 'Accept-Encoding';
                    $response->headers->set('Vary', implode(', ', $existingVary));
                }
            }
        }

        $finalContent = $response->getContent();
        if (is_string($finalContent)) {
            $response->headers->set('Content-Length', (string) strlen($finalContent));
        }

        return $response;
    }
}
