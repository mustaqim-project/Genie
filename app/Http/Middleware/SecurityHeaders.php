<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Terapkan header keamanan HTTP berstandar Enterprise pada seluruh respons Web & API.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(self)');
        $csp = "default-src 'self' https: http: data: blob: ws: wss:; "
            . "script-src 'self' 'unsafe-inline' 'unsafe-eval' https: http: data: blob:; "
            . "style-src 'self' 'unsafe-inline' https: http: data: blob:; "
            . "font-src 'self' https: http: data: blob:; "
            . "img-src 'self' https: http: data: blob:; "
            . "connect-src 'self' https: http: ws: wss: data: blob:; "
            . "media-src 'self' https: http: data: blob:; "
            . "frame-src 'self' https: http: data: blob:; "
            . "worker-src 'self' https: http: blob:;";
        $reportUri = trim((string) config('security.csp_report_uri', ''));
        if ($reportUri !== '' && !preg_match('/[;\r\n]/', $reportUri)) {
            $csp .= " report-uri {$reportUri};";
        }

        $headerName = config('security.csp_enforce', false)
            ? 'Content-Security-Policy'
            : 'Content-Security-Policy-Report-Only';

        $response->headers->set($headerName, $csp);

        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
