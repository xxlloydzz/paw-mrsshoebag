<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Header keamanan HTTP standar & perlindungan kebocoran referer/cache untuk halaman sensitif.
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if (app()->environment('production') || $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Halaman pesanan memakai token query (?t=...), jadi jangan kirim Referer ke situs lain.
        $isOrderTokenRoute = $request->is('customer/orders/*', 'reset-password/*');
        $response->headers->set(
            'Referrer-Policy',
            $isOrderTokenRoute ? 'no-referrer' : 'strict-origin-when-cross-origin'
        );

        $response->headers->set(
            'Content-Security-Policy',
            "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; img-src 'self' data: blob:; font-src 'self' data: https://fonts.gstatic.com; form-action 'self' https://*.xendit.co; frame-ancestors 'none'; base-uri 'self'"
        );

        // Cegah browser/proxy menyimpan salinan cache disk untuk halaman privat & data pesanan.
        $isSensitive = $request->user() !== null || $isOrderTokenRoute || $request->is('admin/*') || $request->is('customer/*');
        $isDownload = str_contains((string) $response->headers->get('Content-Disposition'), 'attachment');
        if ($isSensitive && ! $isDownload) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
            $response->headers->set('Pragma', 'no-cache');
        }

        $response->headers->remove('X-Powered-By');
        if (function_exists('header_remove') && ! headers_sent()) {
            @header_remove('X-Powered-By');
        }

        return $response;
    }
}
