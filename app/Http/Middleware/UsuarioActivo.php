<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Paso 10: si un administrador desactiva a un usuario que tiene la sesión abierta,
 * en su siguiente acción se cierra la sesión y vuelve al login con un aviso.
 */
class UsuarioActivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario && ! $usuario->activo) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors(['email' => 'Su cuenta fue desactivada. Contacte al administrador del sistema.']);
        }

        return $next($request);
    }
}
