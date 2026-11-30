<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Seguridad (2026-11-30): cabeceras HTTP en todas las respuestas (pantallas, PDF, Excel y escaneos).
 */
class CabecerasSeguridad
{
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);
        $h = $respuesta->headers;

        // Impide que otro sitio muestre el sistema dentro de un marco (clickjacking)
        $h->set('X-Frame-Options', 'SAMEORIGIN');
        // El navegador respeta el tipo de archivo declarado (un escaneo no se interpreta como página)
        $h->set('X-Content-Type-Options', 'nosniff');
        // Al salir hacia otro sitio no se envía la dirección completa (folios, filtros)
        $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // El sistema no usa cámara, micrófono ni ubicación
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // Solo con HTTPS: el navegador recordará usar siempre HTTPS durante un año
        if ($request->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $respuesta;
    }
}
