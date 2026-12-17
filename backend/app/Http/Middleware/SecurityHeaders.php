<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds protective headers to EVERY answer, including error answers (A02).
 *
 *  X-Content-Type-Options  browser must trust our Content-Type (no guessing a "picture" is a script)
 *  X-Frame-Options         nobody may show our pages in a frame (clickjacking)
 *  Referrer-Policy         do not leak full addresses to other sites
 *  Permissions-Policy      switch off browser features we never use
 *  Content-Security-Policy for API answers: they are data, so allow nothing at all
 *  Strict-Transport-Security only when the request already came over https
 *
 * The React pages are served by the frontend host, which must send its own
 * policy (see docs/FRONTEND-SECURITY-HEADERS.md).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        if ($request->is('api/*', 'sanctum/*')) {
            $headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
        }

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Do not advertise the PHP version.
        $headers->remove('X-Powered-By');

        return $response;
    }
}
