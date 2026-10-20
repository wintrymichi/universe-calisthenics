<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header di sicurezza su ogni risposta: CSP restrittiva, niente sniffing del tipo,
 * niente incorporamento in siti esterni, HSTS in produzione.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $script = ["'self'"];
        $style = ["'self'"];
        $connect = ["'self'"];

        // Solo in sviluppo, con il server di Vite acceso.
        if (! app()->isProduction() && Vite::isRunningHot()) {
            $hot = rtrim((string) @file_get_contents(public_path('hot')));
            $script[] = $hot;
            $style[] = $hot;
            $connect[] = $hot;
            $connect[] = preg_replace('#^http#', 'ws', $hot);
        }

        $policy = [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "object-src 'none'",
            "img-src 'self'",
            "font-src 'self'",
            'style-src '.implode(' ', $style),
            'script-src '.implode(' ', $script),
            'connect-src '.implode(' ', $connect),
        ];

        if ($request->isSecure()) {
            $policy[] = 'upgrade-insecure-requests';
        }

        $headers = $response->headers;

        // Le risposte che hanno già una loro CSP (es. gli allegati scaricati) la mantengono.
        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', implode('; ', $policy));
        }

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if ($request->isSecure() && app()->isProduction()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // L'intestazione la aggiunge PHP stesso (expose_php): si toglie anche da lì.
        $headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
