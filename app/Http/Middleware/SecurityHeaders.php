<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);
        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Referrer-Policy', 'same-origin');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        if (str_starts_with((string) $headers->get('Content-Type', 'text/html'), 'text/html')) {
            // Only this site's own scripts run, and a page can only talk to this site, so nothing could send CVs elsewhere.
            // Livewire builds its expressions at run time, which needs 'unsafe-eval'.
            $headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'", "script-src 'self' 'nonce-$nonce' 'unsafe-eval'", "style-src 'self' 'unsafe-inline'", "img-src 'self' data: blob:",
                "font-src 'self'", "connect-src 'self'", "frame-src 'self'", "frame-ancestors 'self'", "object-src 'none'", "base-uri 'self'", "form-action 'self'",
            ]));
            // After signing out, the Back button must not show a page with someone's details.
            if ($request->user()) {
                $headers->set('Cache-Control', 'no-store, private');
            }
        }

        return $response;
    }
}
