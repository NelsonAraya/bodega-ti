<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * Firma del usuario de bodega que emitió el acta (Entrada o Salida).
 * Al emitir el acta se copia la firma del Perfil al acta: si después el usuario la cambia, el acta no cambia.
 */
trait TieneFirmaBodega
{
    /** Copia la firma actual del usuario al acta (si la tiene). Se llama una sola vez, al emitir el acta. */
    public function estamparFirmaBodega(User $usuario): void
    {
        $disco = Storage::disk('local');

        if (! $usuario->firma || ! $disco->exists($usuario->firma)) {
            return;
        }

        $carpeta = $this instanceof \App\Models\Entrada ? 'entradas' : 'salidas';
        $ruta = "actas-firmadas/{$carpeta}/{$this->anio}/{$this->folio}-firma-bodega.png";
        $disco->copy($usuario->firma, $ruta);

        $this->forceFill(['firma_bodega' => $ruta])->saveQuietly();
    }

    public function firmaBodegaDataUri(): ?string
    {
        $disco = Storage::disk('local');

        return $this->firma_bodega && $disco->exists($this->firma_bodega)
            ? 'data:image/png;base64,'.base64_encode($disco->get($this->firma_bodega))
            : null;
    }
}
