<?php

namespace App\Services;

use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Ciclo de vida de una solicitud de insumos (acta de pedido).
 * No toca el stock: eso ocurre solo al emitir el acta de entrega (InventarioService).
 */
class SolicitudService
{
    /**
     * @param  array  $datos  cabecera (departamento_id, solicitante_*, medio, comentario)
     * @param  array  $items  [['producto_id' => 1, 'cantidad' => 10], ...]
     */
    public function registrar(array $datos, array $items, User $usuario): Solicitud
    {
        return DB::transaction(function () use ($datos, $items, $usuario) {
            $fecha = $datos['fecha'] ?? now();
            $anio = $fecha->year;
            $numero = (Solicitud::where('anio', $anio)->lockForUpdate()->max('numero') ?? 0) + 1;

            $solicitud = Solicitud::create(['fecha' => $fecha] + $datos + [
                'anio' => $anio,
                'numero' => $numero,
                'folio' => sprintf('%s-%d-%04d', Solicitud::PREFIJO, $anio, $numero),
                'user_id' => $usuario->id,
            ]);

            foreach ($items as $item) {
                $solicitud->detalles()->create([
                    'producto_id' => $item['producto_id'],
                    'cantidad_solicitada' => (int) $item['cantidad'],
                ]);
            }

            return $solicitud;
        });
    }

    /**
     * Aprueba la solicitud. Se puede aprobar menos de lo pedido (incluso 0 en algún producto),
     * pero al menos un producto debe quedar con cantidad aprobada.
     *
     * @param  array  $aprobadas  [detalle_id => cantidad aprobada]
     */
    public function aprobar(Solicitud $solicitud, array $aprobadas, ?string $observacion, User $usuario): Solicitud
    {
        return DB::transaction(function () use ($solicitud, $aprobadas, $observacion, $usuario) {
            $solicitud = $this->bloquearPendiente($solicitud);

            foreach ($solicitud->detalles as $detalle) {
                $cantidad = (int) ($aprobadas[$detalle->id] ?? 0);
                if ($cantidad < 0 || $cantidad > $detalle->cantidad_solicitada) {
                    throw new InvalidArgumentException("La cantidad aprobada de {$detalle->producto->nombre} debe estar entre 0 y {$detalle->cantidad_solicitada}.");
                }
                $detalle->update(['cantidad_aprobada' => $cantidad]);
            }

            if ($solicitud->detalles->sum('cantidad_aprobada') === 0) {
                throw new InvalidArgumentException('Debe aprobar al menos un producto. Si no se entregará nada, rechace la solicitud.');
            }

            return $this->cerrarRevision($solicitud, 'aprobada', $observacion, $usuario);
        });
    }

    public function rechazar(Solicitud $solicitud, string $motivo, User $usuario): Solicitud
    {
        return DB::transaction(fn () => $this->cerrarRevision($this->bloquearPendiente($solicitud), 'rechazada', $motivo, $usuario));
    }

    /** El solicitante retira su solicitud mientras sigue pendiente. */
    public function cancelar(Solicitud $solicitud): Solicitud
    {
        return DB::transaction(function () use ($solicitud) {
            $solicitud = $this->bloquearPendiente($solicitud);
            $solicitud->forceFill(['estado' => 'cancelada', 'cancelada_at' => now()])->save();

            return $solicitud;
        });
    }

    /**
     * Antes de emitir un acta de entrega desde una solicitud: la solicitud debe estar por entregar y cada
     * producto debe estar en ella con saldo suficiente. Se llama dentro de la transacción de la salida.
     *
     * @param  array  $items  [['producto_id' => 1, 'cantidad' => 10], ...]
     */
    public function verificarDespacho(int $solicitudId, int $departamentoId, array $items): Solicitud
    {
        $solicitud = Solicitud::whereKey($solicitudId)->lockForUpdate()->firstOrFail()->load('detalles.producto');

        if (! $solicitud->porEntregar()) {
            throw new InvalidArgumentException("La solicitud {$solicitud->folio} no tiene nada por entregar (estado: {$solicitud->estado_texto}).");
        }
        if ((int) $solicitud->departamento_id !== $departamentoId) {
            throw new InvalidArgumentException("La solicitud {$solicitud->folio} es para otro centro de costo.");
        }

        $detalles = $solicitud->detalles->keyBy('producto_id');
        foreach ($items as $item) {
            $detalle = $detalles->get($item['producto_id']);
            if (! $detalle) {
                throw new InvalidArgumentException("Un producto no está en la solicitud {$solicitud->folio}. Entréguelo con una salida aparte.");
            }
            if ((int) $item['cantidad'] > $detalle->saldo) {
                throw new InvalidArgumentException("De {$detalle->producto->nombre} quedan {$detalle->saldo} por entregar en la solicitud {$solicitud->folio}.");
            }
        }

        return $solicitud;
    }

    /**
     * Recalcula lo entregado de cada producto (actas de entrega vigentes de la solicitud) y su estado.
     * Se llama al despachar y al anular un acta de entrega asociada.
     */
    public function recalcular(int $solicitudId): Solicitud
    {
        return DB::transaction(function () use ($solicitudId) {
            $solicitud = Solicitud::whereKey($solicitudId)->lockForUpdate()->firstOrFail()->load('detalles');

            $entregado = DB::table('salida_detalles')
                ->join('salidas', 'salidas.id', '=', 'salida_detalles.salida_id')
                ->where('salidas.solicitud_id', $solicitud->id)
                ->where('salidas.estado', '!=', 'anulada')
                ->groupBy('salida_detalles.producto_id')
                ->selectRaw('salida_detalles.producto_id, SUM(salida_detalles.cantidad) as total')
                ->pluck('total', 'producto_id');

            foreach ($solicitud->detalles as $detalle) {
                $detalle->update(['cantidad_entregada' => (int) ($entregado[$detalle->producto_id] ?? 0)]);
            }

            if ($solicitud->fueAprobada()) {
                $solicitud->estado = match (true) {
                    $solicitud->total_saldo === 0 => 'entregada',
                    $solicitud->saldo_cerrado_at !== null => 'cerrada',
                    $solicitud->total_entregado === 0 => 'aprobada',
                    default => 'parcial',
                };
                $solicitud->save();
            }

            return $solicitud;
        });
    }

    /** Lo que falta entregar ya no se entregará (p. ej. el producto se descontinuó o ya no lo necesitan). */
    public function cerrarSaldo(Solicitud $solicitud, string $motivo, User $usuario): Solicitud
    {
        return DB::transaction(function () use ($solicitud, $motivo, $usuario) {
            $solicitud = Solicitud::whereKey($solicitud->id)->lockForUpdate()->firstOrFail()->load('detalles');
            if (! $solicitud->porEntregar()) {
                throw new InvalidArgumentException("La solicitud {$solicitud->folio} no tiene saldo por entregar.");
            }

            $solicitud->forceFill([
                'estado' => 'cerrada',
                'saldo_cerrado_at' => now(),
                'saldo_cerrado_por' => $usuario->id,
                'motivo_cierre_saldo' => $motivo,
            ])->save();

            return $solicitud;
        });
    }

    private function bloquearPendiente(Solicitud $solicitud): Solicitud
    {
        $solicitud = Solicitud::whereKey($solicitud->id)->lockForUpdate()->firstOrFail();
        if (! $solicitud->estaPendiente()) {
            throw new InvalidArgumentException("La solicitud {$solicitud->folio} ya no está pendiente (estado: {$solicitud->estado_texto}).");
        }

        return $solicitud->load('detalles.producto');
    }

    private function cerrarRevision(Solicitud $solicitud, string $estado, ?string $observacion, User $usuario): Solicitud
    {
        $solicitud->forceFill([
            'estado' => $estado,
            'revisada_por' => $usuario->id,
            'revisada_at' => now(),
            'observacion_revision' => $observacion ?: null,
        ])->save();

        return $solicitud;
    }
}
