<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser protections on every page:
 *
 * - no other site may show our pages in a frame (clickjacking the Confirm / Cancel buttons
 *   in the console, or the pay page);
 * - files are never guessed as another type, referrers do not leak paths to other sites;
 * - the camera is ours only (gate scanner, photos), microphone and others are off;
 * - HTTPS only, once the site is served over HTTPS in production.
 *
 * Signed-in pages (console, member app) are also kept out of shared caches.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=(self "https://api.razorpay.com" "https://checkout.razorpay.com")');

        if ($request->isSecure() && app()->isProduction()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if ($request->is('admin', 'admin/*', 'app', 'app/*') && $request->user() !== null) {
            $headers->set('Cache-Control', 'private, no-store, max-age=0');
        }

        return $response;
    }
}
