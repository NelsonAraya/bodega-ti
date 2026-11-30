<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Paso 10: cierra la sesión de usuarios desactivados
        $middleware->web(append: [\App\Http\Middleware\UsuarioActivo::class, \App\Http\Middleware\LimpiarFiltros::class]);
        // Seguridad: cabeceras HTTP en todas las respuestas
        $middleware->append(\App\Http\Middleware\CabecerasSeguridad::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
