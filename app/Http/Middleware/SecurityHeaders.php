<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $nonce = null;
        if (config('app.env') === 'production') {
            $nonce = Vite::useCspNonce();
        }

        $response = $next($request);

        // En-têtes de protection (tous environnements)
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'geolocation=(), microphone=(), camera=(), payment=()');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');

        // Uniquement en production (ne casse pas le dev Vite)
        if (config('app.env') === 'production') {
            // Les fichiers utilisateurs peuvent être servis depuis un stockage
            // objet (R2 / B2 / Supabase) : on autorise son host pour les images.
            $mediaHost = parse_url((string) config('filesystems.disks.s3.url'), PHP_URL_HOST)
                ?: parse_url((string) config('filesystems.disks.s3.endpoint'), PHP_URL_HOST);

            $imgSrc = "img-src 'self' data:";
            if ($mediaHost) {
                $imgSrc .= " https://{$mediaHost}";
            }

            $scriptSrc = $nonce
                ? "script-src 'self' 'nonce-{$nonce}' https://cdn.jsdelivr.net"
                : "script-src 'self' https://cdn.jsdelivr.net";

            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
            $response->headers->set('Content-Security-Policy',
                "default-src 'self'; {$scriptSrc}; " .
                "style-src 'self' 'unsafe-inline' https://fonts.bunny.net; {$imgSrc}; " .
                "font-src 'self' data: https://fonts.bunny.net; " .
                "connect-src 'self'; frame-ancestors 'none'; object-src 'none'; base-uri 'self'"
            );
        }

        return $response;
    }
}
