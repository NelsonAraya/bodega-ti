<?php

namespace App\Exports;

use App\Models\Entrada;
use App\Models\Salida;
use App\Support\ExcelExport;
use App\Support\Rut;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Planillas Excel de los listados de entradas y salidas (Paso 9).
 * Hoja 1: una fila por acta. Hoja 2: una fila por producto de cada acta.
 */
class ActasExport
{
    public static function entradas(Collection $entradas, array $info): StreamedResponse
    {
        $actas = $entradas->map(fn (Entrada $e) => [
            $e->folio,
            $e->fecha,
            $e->estado_texto,
            $e->proveedor?->razon_social,
            trim($e->tipo_documento.' '.($e->numero_documento ? 'N° '.$e->numero_documento : '')),
            $e->entregado_por_nombre,
            Rut::formatear($e->entregado_por_rut),
            $e->usuario?->name,
            $e->detalles->count(),
            $e->total_unidades,
            $e->monto_total,
            $e->estaAnulada() ? $e->motivo_anulacion : null,
        ]);

        $detalle = $entradas->flatMap(fn (Entrada $e) => $e->detalles->map(fn ($d) => [
            $e->folio, $e->fecha, $e->estado_texto, $e->proveedor?->razon_social,
            $d->producto->codigo, $d->producto->nombre, $d->producto->unidad_medida,
            $d->cantidad, $d->precio_unitario, $d->precio_unitario !== null ? $d->cantidad * $d->precio_unitario : null,
        ]));

        $vigentes = $entradas->reject->estaAnulada();
        $info[] = 'Los totales consideran solo actas vigentes (no anuladas).';

        return (new ExcelExport)
            ->hoja('Actas de recepción', 'Entradas a bodega · Actas de recepción', $info, [
                ['Folio', 'texto'], ['Fecha', 'fecha_hora'], ['Estado', 'texto'], ['Proveedor', 'texto'], ['Documento', 'texto'],
                ['Entregó', 'texto'], ['RUT entregó', 'texto'], ['Recibió (bodega)', 'texto'], ['Productos', 'entero'],
                ['Unidades', 'entero'], ['Monto', 'pesos'], ['Motivo anulación', 'texto'],
            ], $actas, totales: [9 => $vigentes->sum('total_unidades'), 10 => $vigentes->sum('monto_total')])
            ->hoja('Detalle productos', 'Entradas a bodega · Detalle por producto', $info, [
                ['Folio', 'texto'], ['Fecha', 'fecha_hora'], ['Estado', 'texto'], ['Proveedor', 'texto'],
                ['Código', 'texto'], ['Producto', 'texto'], ['Unidad', 'texto'],
                ['Cantidad', 'entero'], ['Precio unitario', 'pesos'], ['Subtotal', 'pesos'],
            ], $detalle)
            ->descargar(ExcelExport::nombreArchivo('Entradas'));
    }

    public static function salidas(Collection $salidas, array $info): StreamedResponse
    {
        $actas = $salidas->map(fn (Salida $s) => [
            $s->folio,
            $s->fecha,
            $s->estado_texto,
            $s->departamento?->nombre,
            $s->recibido_por_nombre,
            Rut::formatear($s->recibido_por_rut),
            $s->recibido_por_cargo,
            $s->usuario?->name,
            $s->numero_solicitud,
            $s->motivo,
            $s->detalles->count(),
            $s->total_unidades,
            $s->monto_total,
            $s->estaAnulada() ? $s->motivo_anulacion : null,
        ]);

        $detalle = $salidas->flatMap(fn (Salida $s) => $s->detalles->map(fn ($d) => [
            $s->folio, $s->fecha, $s->estado_texto, $s->departamento?->nombre, $s->recibido_por_nombre,
            $d->producto->codigo, $d->producto->nombre, $d->producto->unidad_medida,
            $d->cantidad, $d->precio_unitario, $d->precio_unitario !== null ? $d->cantidad * $d->precio_unitario : null,
        ]));

        $vigentes = $salidas->reject->estaAnulada();
        $info[] = 'Los totales consideran solo actas vigentes (no anuladas).';

        return (new ExcelExport)
            ->hoja('Actas de entrega', 'Salidas a centros de costo · Actas de entrega', $info, [
                ['Folio', 'texto'], ['Fecha', 'fecha_hora'], ['Estado', 'texto'], ['Centro de costo', 'texto'],
                ['Recibió', 'texto'], ['RUT recibió', 'texto'], ['Cargo', 'texto'], ['Entregó (bodega)', 'texto'],
                ['N° solicitud', 'texto'], ['Motivo', 'texto'], ['Productos', 'entero'], ['Unidades', 'entero'],
                ['Valor referencia', 'pesos'], ['Motivo anulación', 'texto'],
            ], $actas, totales: [11 => $vigentes->sum('total_unidades'), 12 => $vigentes->sum('monto_total')])
            ->hoja('Detalle productos', 'Salidas a centros de costo · Detalle por producto', $info, [
                ['Folio', 'texto'], ['Fecha', 'fecha_hora'], ['Estado', 'texto'], ['Centro de costo', 'texto'], ['Recibió', 'texto'],
                ['Código', 'texto'], ['Producto', 'texto'], ['Unidad', 'texto'],
                ['Cantidad', 'entero'], ['Valor unitario', 'pesos'], ['Subtotal', 'pesos'],
            ], $detalle)
            ->descargar(ExcelExport::nombreArchivo('Salidas'));
    }
}
