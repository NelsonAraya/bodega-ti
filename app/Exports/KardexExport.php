<?php

namespace App\Exports;

use App\Models\Departamento;
use App\Models\Entrada;
use App\Models\Movimiento;
use App\Models\Producto;
use App\Support\ExcelExport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Planillas Excel del kardex (Paso 9). */
class KardexExport
{
    /** Listado de productos con stock y movimientos. */
    public static function productos(Collection $productos, array $filtros): StreamedResponse
    {
        $filas = $productos->map(fn (Producto $p) => [
            $p->codigo,
            $p->nombre,
            $p->categoria?->nombre,
            $p->unidad_medida,
            $p->stock_actual,
            $p->stock_minimo,
            $p->movimientos_count,
            $p->ultimo_movimiento ? Carbon::parse($p->ultimo_movimiento) : null,
            $p->activo ? 'Activo' : 'Inactivo',
        ]);

        return (new ExcelExport)
            ->hoja('Productos', 'Kardex · Listado de productos', [
                ExcelExport::periodo($filtros['desde'] ?? null, $filtros['hasta'] ?? null).' (columna Movimientos)',
            ], [
                ['Código', 'texto'], ['Producto', 'texto'], ['Categoría', 'texto'], ['Unidad', 'texto'],
                ['Stock actual', 'entero'], ['Stock mínimo', 'entero'], ['Movimientos', 'entero'],
                ['Último movimiento', 'fecha_hora'], ['Estado', 'texto'],
            ], $filas)
            ->descargar(ExcelExport::nombreArchivo('Kardex productos'));
    }

    /** Kardex de un producto: todos los movimientos del filtro con su saldo. */
    public static function producto(Producto $producto, Collection $movimientos, object $totales, ?int $saldoInicial, ?int $saldoFinal, array $filtros): StreamedResponse
    {
        $filas = $movimientos->map(fn (Movimiento $m) => [
            $m->fecha,
            $m->tipo_texto,
            $m->documento?->folio,
            $m->folio_solicitud,
            $m->departamento?->nombre
                ?? ($m->documento instanceof Entrada ? ($m->documento->proveedor?->razon_social ?? $m->documento->entregado_por_nombre) : null),
            ...$m->columnasKardex(), // ingreso, egreso (la anulación descuenta en la columna del movimiento que anula)
            $m->stock_posterior,
            $m->usuario?->name,
            $m->observacion,
        ]);

        $info = [
            "Producto: {$producto->codigo} · {$producto->nombre} ({$producto->unidad_medida})",
            "Stock actual: {$producto->stock_actual} · Stock mínimo: {$producto->stock_minimo}",
            ExcelExport::periodo($filtros['desde'] ?? null, $filtros['hasta'] ?? null)
                .(! empty($filtros['tipo']) ? ' · Tipo: '.Movimiento::TIPOS[$filtros['tipo']] : '')
                .(! empty($filtros['solicitud']) ? ' · Solicitud: '.$filtros['solicitud'] : ''),
            'Saldo inicial: '.($saldoInicial ?? '—').' · Saldo final: '.($saldoFinal ?? '—'),
        ];

        return (new ExcelExport)
            ->hoja('Kardex', 'Kardex de producto', $info, [
                ['Fecha', 'fecha_hora'], ['Tipo', 'texto'], ['Acta', 'texto'], ['Solicitud', 'texto'], ['Centro de costo / proveedor', 'texto'],
                ['Ingreso', 'entero'], ['Egreso', 'entero'], ['Saldo', 'entero'], ['Usuario', 'texto'], ['Observación', 'texto'],
            ], $filas, totales: [5 => (int) $totales->ingresos, 6 => (int) $totales->egresos, 7 => $saldoFinal])
            ->descargar(ExcelExport::nombreArchivo("Kardex {$producto->codigo}"));
    }

    /** Resumen de consumo por departamento. */
    public static function departamentos(Collection $filas, array $filtros, ?Producto $producto): StreamedResponse
    {
        $datos = $filas->map(fn ($f) => [
            $f->departamento->nombre,
            $f->departamento->area?->nombre,
            $f->actas,
            $f->entregado,
            $f->anulado,
            $f->neto,
            $f->ultima_entrega ? Carbon::parse($f->ultima_entrega) : null,
        ]);

        $info = [ExcelExport::periodo($filtros['desde'] ?? null, $filtros['hasta'] ?? null)];
        if ($producto) {
            $info[] = "Producto: {$producto->nombre}";
        }

        return (new ExcelExport)
            ->hoja('Centros de costo', 'Kardex · Resumen por centro de costo', $info, [
                ['Centro de costo', 'texto'], ['Departamento', 'texto'], ['Actas de entrega', 'entero'],
                ['Unidades entregadas', 'entero'], ['Devueltas (anulación)', 'entero'], ['Total neto', 'entero'],
                ['Última entrega', 'fecha_hora'],
            ], $datos, totales: [
                2 => $filas->sum('actas'), 3 => $filas->sum('entregado'), 4 => $filas->sum('anulado'), 5 => $filas->sum('neto'),
            ])
            ->descargar(ExcelExport::nombreArchivo('Kardex centros de costo'));
    }

    /** Kardex de un departamento: totales por producto y detalle de entregas. */
    public static function departamento(Departamento $departamento, Collection $porProducto, Collection $movimientos, array $filtros, ?Producto $producto): StreamedResponse
    {
        $info = ["Centro de costo: {$departamento->nombre}", ExcelExport::periodo($filtros['desde'] ?? null, $filtros['hasta'] ?? null)];
        if ($producto) {
            $info[] = "Producto: {$producto->nombre}";
        }
        if (! empty($filtros['solicitud'])) {
            $info[] = "Solicitud: {$filtros['solicitud']}";
        }

        $resumen = $porProducto->map(fn ($f) => [
            $f->producto->codigo, $f->producto->nombre, $f->producto->categoria?->nombre, $f->producto->unidad_medida,
            (int) $f->entregado, (int) $f->anulado, (int) $f->neto,
        ]);

        $detalle = $movimientos->map(fn (Movimiento $m) => [
            $m->fecha,
            $m->tipo_texto,
            $m->documento?->folio,
            $m->folio_solicitud,
            $m->producto->codigo,
            $m->producto->nombre,
            -$m->cantidad, // salida → entregado (+); anulación → devuelto (−)
            $m->documento?->recibido_por_nombre,
            $m->usuario?->name,
        ]);

        return (new ExcelExport)
            ->hoja('Por producto', 'Kardex de centro de costo · Total por producto', $info, [
                ['Código', 'texto'], ['Producto', 'texto'], ['Categoría', 'texto'], ['Unidad', 'texto'],
                ['Entregado', 'entero'], ['Devuelto (anulación)', 'entero'], ['Total neto', 'entero'],
            ], $resumen, totales: [
                4 => $porProducto->sum('entregado'), 5 => $porProducto->sum('anulado'), 6 => $porProducto->sum('neto'),
            ])
            ->hoja('Detalle', 'Kardex de centro de costo · Detalle de entregas', $info, [
                ['Fecha', 'fecha_hora'], ['Tipo', 'texto'], ['Acta', 'texto'], ['Solicitud', 'texto'], ['Código', 'texto'], ['Producto', 'texto'],
                ['Cantidad (+ entregado / − devuelto)', 'entero'], ['Recibió', 'texto'], ['Usuario', 'texto'],
            ], $detalle, totales: [6 => -$movimientos->sum('cantidad')])
            ->descargar(ExcelExport::nombreArchivo("Kardex {$departamento->nombre}"));
    }
}
