<?php

namespace App\Services;

use App\Mail\ActaEntregaFirmada;
use App\Models\Salida;
use App\Models\SalidaCorreo;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Envía el acta de entrega firmada por correo y deja registro del envío. */
class CorreoActa
{
    /** Devuelve true si se envió; si el servidor de correo falla, lo anota en el log y devuelve false. */
    public function enviar(Salida $salida, string $email, string $origen, ?User $usuario = null, ?string $ip = null): bool
    {
        try {
            Mail::to($email)->send(new ActaEntregaFirmada($salida));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        SalidaCorreo::create([
            'salida_id' => $salida->id,
            'email' => $email,
            'origen' => $origen,
            'user_id' => $usuario?->id,
            'ip' => $ip,
        ]);

        return true;
    }
}
