<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Entrada;
use App\Models\Salida;
use App\Services\AnulacionNoPermitidaException;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Acciones comunes a las actas de recepción y de entrega (Paso 5):
 * subir el escaneo firmado, verlo y anular el acta.
 */
trait GestionaActas
{
    /** Disco privado: los escaneos solo se ven con sesión iniciada. */
    protected string $discoActas = 'local';

    /**
     * Guarda el escaneo del acta firmada y la deja en estado "Firmada".
     * Si ya había un escaneo, lo reemplaza.
     */
    protected function guardarActaFirmada(Request $request, Entrada|Salida $acta, string $carpeta): RedirectResponse
    {
        if ($acta->estaAnulada()) {
            return back()->with('error', 'No se puede subir el escaneo de un acta anulada.');
        }

        $request->validate([
            'archivo' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], [
            'archivo.required' => 'Seleccione el archivo del acta firmada.',
            'archivo.mimes' => 'El archivo debe ser PDF, JPG o PNG.',
            'archivo.max' => 'El archivo no puede pesar más de 10 MB.',
        ]);

        $archivo = $request->file('archivo');
        $ruta = $archivo->storeAs(
            "actas-firmadas/{$carpeta}/{$acta->anio}",
            "{$acta->folio}-firmada-".now()->format('YmdHis').'.'.$archivo->extension(),
            $this->discoActas,
        );

        $anterior = $acta->archivo_firmado;

        // Actualización condicionada: si otra persona la anuló entretanto, no se marca como firmada
        $actualizadas = $acta->newQuery()->whereKey($acta->getKey())->where('estado', '!=', 'anulada')
            ->update(['estado' => 'firmada', 'archivo_firmado' => $ruta, 'updated_at' => now()]);

        if ($actualizadas === 0) {
            Storage::disk($this->discoActas)->delete($ruta);

            return back()->with('error', 'No se puede subir el escaneo de un acta anulada.');
        }

        if ($anterior && $anterior !== $ruta) {
            Storage::disk($this->discoActas)->delete($anterior);
        }

        return back()->with('success', $anterior
            ? "Escaneo del acta {$acta->folio} reemplazado."
            : "Acta {$acta->folio} firmada cargada. Estado: Firmada.");
    }

    /** Muestra el escaneo firmado (en el navegador; ?descargar=1 para descargar). */
    protected function mostrarActaFirmada(Request $request, Entrada|Salida $acta)
    {
        $disco = Storage::disk($this->discoActas);
        abort_unless($acta->archivo_firmado && $disco->exists($acta->archivo_firmado), 404, 'El acta no tiene escaneo firmado.');

        $nombre = "{$acta->folio}-firmada.".pathinfo($acta->archivo_firmado, PATHINFO_EXTENSION);

        return $request->boolean('descargar')
            ? $disco->download($acta->archivo_firmado, $nombre)
            : $disco->response($acta->archivo_firmado, $nombre);
    }

    /**
     * Valida el motivo y ejecuta la anulación (que revierte el stock en InventarioService).
     *
     * @param  Closure(string $motivo): mixed  $anular
     */
    protected function anularActa(Request $request, Entrada|Salida $acta, Closure $anular): RedirectResponse
    {
        if ($request->user()->cannot('anular', $acta)) {
            return back()->with('error', "El acta {$acta->folio} es de ".$acta->fecha->translatedFormat('F \\d\\e Y')
                .', un mes ya informado. Solo un administrador puede anularla.');
        }

        $datos = $request->validate([
            'motivo_anulacion' => ['required', 'string', 'min:10', 'max:255'],
        ], [
            'motivo_anulacion.required' => 'Indique el motivo de la anulación.',
            'motivo_anulacion.min' => 'Describa el motivo con al menos 10 caracteres.',
        ], [
            'motivo_anulacion' => 'motivo de anulación',
        ]);

        try {
            $anular(trim($datos['motivo_anulacion']));
        } catch (AnulacionNoPermitidaException $e) {
            return back()->with('error', $e->getMessage());
        }

        $mensaje = "Acta {$acta->folio} anulada. El stock fue revertido y quedó registrado en el kardex.";
        if ($acta->esDeMesAnterior()) {
            $mensaje .= ' Por ser de un mes anterior, la anulación aparecerá en el informe mensual de '.now()->translatedFormat('F').'.';
        }

        return back()->with('success', $mensaje);
    }
}
