<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Seguridad (2026-11-30): toda contraseña nueva (usuarios, perfil, bodega:crear-admin) exige
        // 10 caracteres con letras y números. Sin consultas a sitios externos (pedido del usuario).
        \Illuminate\Validation\Rules\Password::defaults(
            fn () => \Illuminate\Validation\Rules\Password::min(10)->letters()->numbers()
        );

        // Nombres cortos para los documentos del kardex (movimientos.documento_type)
        \Illuminate\Database\Eloquent\Relations\Relation::morphMap([
            'entrada' => \App\Models\Entrada::class,
            'salida' => \App\Models\Salida::class,
        ]);

        // Permisos (Paso 10): "operar" = registrar y modificar; "administrar" = gestionar usuarios
        Gate::define('operar', fn (User $u) => $u->activo && $u->puedeOperar());
        Gate::define('administrar', fn (User $u) => $u->activo && $u->esAdmin());
        // Anular: quien opera puede anular actas del mes en curso; las de meses anteriores (ya informados), solo admin
        Gate::define('anular', fn (User $u, \App\Models\Entrada|\App\Models\Salida $acta) => $u->activo && $u->puedeOperar()
            && (! $acta->esDeMesAnterior() || $u->esAdmin()));

        // "ver" = pantallas internas de la bodega (Inicio, actas, kardex, alertas). El solicitante no las ve.
        Gate::define('ver', fn (User $u) => $u->activo && ! $u->esSolicitante());

        // Solicitudes de insumos: las crea el solicitante (para sus centros autorizados) o la bodega a nombre de alguien
        Gate::define('solicitar', fn (User $u) => $u->activo && ($u->esSolicitante() || $u->puedeOperar()));
        Gate::define('ver-solicitud', fn (User $u, \App\Models\Solicitud $s) => $u->activo
            && (! $u->esSolicitante() || (int) $s->user_id === (int) $u->id));
        Gate::define('cancelar-solicitud', fn (User $u, \App\Models\Solicitud $s) => $u->activo
            && (int) $s->user_id === (int) $u->id && $s->estaPendiente());

        // Contadores del menú: productos bajo stock mínimo (Paso 7) y solicitudes por revisar
        \Illuminate\Support\Facades\View::composer('layouts.navigation', function ($view) {
            $usuario = auth()->user();
            $view->with('alertasStock', $usuario && ! $usuario->esSolicitante() ? \App\Models\Producto::enAlerta()->count() : 0);
            $view->with('solicitudesPendientes', $usuario?->puedeOperar()
                ? \App\Models\Solicitud::where('estado', 'pendiente')->count() : 0);
        });
    }
}
