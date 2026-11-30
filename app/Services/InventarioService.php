<?php

namespace App\Services;

use App\Models\Entrada;
use App\Models\Movimiento;
use App\Models\Producto;
use App\Models\Salida;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Único punto del sistema que modifica el stock.
 * Todo cambio queda en el kardex (tabla movimientos) con su saldo anterior y posterior.
 */
class InventarioService
{
    public function __construct(private SolicitudService $solicitudes) {}

    /**
     * Registra una entrada a bodega con su acta de recepción.
     *
     * @param  array  $datos  cabecera de la entrada
     * @param  array  $items  [['producto_id' => 1, 'cantidad' => 10, 'precio_unitario' => null], ...]
     */
    public function registrarEntrada(array $datos, array $items, User $usuario): Entrada
    {
        return DB::transaction(function () use ($datos, $items, $usuario) {
            $fecha = $datos['fecha'];
            [$anio, $numero, $folio] = $this->siguienteFolio(Entrada::class, Entrada::PREFIJO, $fecha->year);

            $entrada = Entrada::create($datos + [
                'anio' => $anio,
                'numero' => $numero,
                'folio' => $folio,
                'user_id' => $usuario->id,
            ]);

            foreach ($items as $item) {
                $entrada->detalles()->create($item);

                $this->moverStock(
                    productoId: $item['producto_id'],
                    cantidad: (int) $item['cantidad'],
                    tipo: 'entrada',
                    documento: $entrada,
                    usuario: $usuario,
                    fecha: $fecha,
                    observacion: "Acta de recepción {$folio}",
                );
            }

            return $entrada;
        });
    }

    /**
     * Registra una salida (entrega a un departamento) con su acta de entrega.
     * Lanza StockInsuficienteException si algún producto no alcanza; en ese caso no se guarda nada.
     * Si viene solicitud_id, despacha esa solicitud: verifica el saldo (InvalidArgumentException si no alcanza)
     * y luego actualiza lo entregado y su estado.
     *
     * @param  array  $datos  cabecera de la salida (incluye departamento_id, datos del receptor y opcional solicitud_id)
     * @param  array  $items  [['producto_id' => 1, 'cantidad' => 10], ...]
     */
    public function registrarSalida(array $datos, array $items, User $usuario): Salida
    {
        return DB::transaction(function () use ($datos, $items, $usuario) {
            $fecha = $datos['fecha'];
            if (! empty($datos['solicitud_id'])) {
                $this->solicitudes->verificarDespacho((int) $datos['solicitud_id'], (int) $datos['departamento_id'], $items);
            }
            [$anio, $numero, $folio] = $this->siguienteFolio(Salida::class, Salida::PREFIJO, $fecha->year);

            $salida = Salida::create($datos + [
                'anio' => $anio,
                'numero' => $numero,
                'folio' => $folio,
                'user_id' => $usuario->id,
            ]);

            foreach ($items as $item) {
                $movimiento = $this->moverStock(
                    productoId: $item['producto_id'],
                    cantidad: -1 * (int) $item['cantidad'],
                    tipo: 'salida',
                    documento: $salida,
                    usuario: $usuario,
                    fecha: $fecha,
                    departamentoId: $salida->departamento_id,
                    observacion: "Acta de entrega {$folio}",
                );

                $salida->detalles()->create([
                    'producto_id' => $item['producto_id'],
                    'cantidad' => (int) $item['cantidad'],
                    'precio_unitario' => $movimiento->producto->precio_referencia,
                ]);
            }

            if ($salida->solicitud_id) {
                $this->solicitudes->recalcular($salida->solicitud_id);
            }

            return $salida;
        });
    }

    /**
     * Anula un acta de recepción: descuenta lo que había ingresado y registra movimientos
     * de tipo "anulacion" en el kardex (los movimientos originales no se borran).
     * Si el stock actual no alcanza para revertir (ya se entregó parte), no se guarda nada.
     */
    public function anularEntrada(Entrada $entrada, string $motivo, User $usuario): Entrada
    {
        return $this->anular($entrada, $motivo, $usuario, signo: -1, descripcion: 'acta de recepción');
    }

    /**
     * Anula un acta de entrega: devuelve a bodega lo entregado y registra movimientos
     * de tipo "anulacion" en el kardex asociados al mismo departamento.
     */
    public function anularSalida(Salida $salida, string $motivo, User $usuario): Salida
    {
        return $this->anular($salida, $motivo, $usuario, signo: 1, descripcion: 'acta de entrega');
    }

    /**
     * @param  int  $signo  -1 para revertir una entrada (resta), 1 para revertir una salida (suma)
     */
    protected function anular(Entrada|Salida $documento, string $motivo, User $usuario, int $signo, string $descripcion): Entrada|Salida
    {
        return DB::transaction(function () use ($documento, $motivo, $usuario, $signo, $descripcion) {
            // Bloquea el acta para que no se anule dos veces en paralelo
            $acta = $documento::whereKey($documento->getKey())->lockForUpdate()->firstOrFail();

            if ($acta->estado === 'anulada') {
                throw new AnulacionNoPermitidaException("El {$descripcion} {$acta->folio} ya está anulada.");
            }

            $acta->load('detalles.producto');
            $fecha = now();

            foreach ($acta->detalles as $detalle) {
                try {
                    $this->moverStock(
                        productoId: $detalle->producto_id,
                        cantidad: $signo * (int) $detalle->cantidad,
                        tipo: 'anulacion',
                        documento: $acta,
                        usuario: $usuario,
                        fecha: $fecha,
                        departamentoId: $acta instanceof Salida ? $acta->departamento_id : null,
                        observacion: "Anulación {$descripcion} {$acta->folio}",
                    );
                } catch (StockInsuficienteException $e) {
                    throw new AnulacionNoPermitidaException(sprintf(
                        'No se puede anular el %s %s: de "%s" ingresaron %d unidades con esta acta, pero el stock actual es %d (ya se entregó parte). Anule primero las entregas correspondientes.',
                        $descripcion, $acta->folio, $e->producto->nombre, $e->solicitado, $e->producto->stock_actual,
                    ));
                }
            }

            $acta->forceFill([
                'estado' => 'anulada',
                'anulada_at' => $fecha,
                'anulada_por' => $usuario->id,
                'motivo_anulacion' => $motivo,
            ])->save();

            // Lo entregado con esta acta vuelve a quedar como saldo por entregar de su solicitud
            if ($acta instanceof Salida && $acta->solicitud_id) {
                $this->solicitudes->recalcular($acta->solicitud_id);
            }

            return $acta;
        });
    }

    /**
     * Ajusta el stock de un producto (bloqueando la fila) y registra el movimiento.
     */
    protected function moverStock(
        int $productoId,
        int $cantidad,
        string $tipo,
        Model $documento,
        User $usuario,
        $fecha,
        ?int $departamentoId = null,
        ?string $observacion = null,
    ): Movimiento {
        $producto = Producto::whereKey($productoId)->lockForUpdate()->firstOrFail();

        $anterior = $producto->stock_actual;
        $posterior = $anterior + $cantidad;

        if ($posterior < 0) {
            throw new StockInsuficienteException($producto, abs($cantidad));
        }

        $producto->forceFill(['stock_actual' => $posterior])->save();

        $movimiento = Movimiento::create([
            'producto_id' => $producto->id,
            'tipo' => $tipo,
            'cantidad' => $cantidad,
            'stock_anterior' => $anterior,
            'stock_posterior' => $posterior,
            'fecha' => $fecha,
            'documento_type' => $documento->getMorphClass(),
            'documento_id' => $documento->getKey(),
            'departamento_id' => $departamentoId,
            'user_id' => $usuario->id,
            'observacion' => $observacion,
        ]);

        return $movimiento->setRelation('producto', $producto);
    }

    /**
     * Folio correlativo por año, p. ej. AR-2026-0001. Bloquea para evitar duplicados.
     *
     * @return array{0:int,1:int,2:string}
     */
    protected function siguienteFolio(string $modelo, string $prefijo, int $anio): array
    {
        $ultimo = $modelo::where('anio', $anio)->lockForUpdate()->max('numero');
        $numero = ($ultimo ?? 0) + 1;

        return [$anio, $numero, sprintf('%s-%d-%04d', $prefijo, $anio, $numero)];
    }
}
