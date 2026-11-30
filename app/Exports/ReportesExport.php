<?php

namespace App\Exports;

use App\Support\ExcelExport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Planillas Excel de reportes y reposición (Paso 9). */
class ReportesExport
{
    /**
     * Reporte de consumo: ranking por departamento, consumo mensual y productos.
     *
     * @param  array<int,string>  $info  período y filtros aplicados, ya en texto
     */
    public static function consumo(object $totales, Collection $departamentos, Collection $meses, Collection $productos, array $info): StreamedResponse
    {
        $info[] = sprintf(
            'Totales: %s unidades · $ %s estimado · %s actas de entrega · %s centros de costo',
            number_format($totales->unidades, 0, ',', '.'),
            number_format($totales->valor, 0, ',', '.'),
            $totales->actas,
            $totales->departamentos,
        );
        $info[] = 'El consumo descuenta las actas anuladas. El valor usa el precio de referencia al momento de la entrega.';

        $porcentaje = fn ($v, $t) => $t > 0 ? round($v / $t * 100, 1) : 0;

        $filasDeptos = $departamentos->values()->map(fn ($f, $i) => [
            $i + 1, $f->nombre, $f->area, $f->actas, $f->unidades, $porcentaje($f->unidades, $totales->unidades), $f->valor,
        ]);

        $filasMeses = $meses->map(fn ($f) => [$f->etiqueta, $f->actas, $f->unidades, $f->valor]);

        $filasProductos = $productos->values()->map(fn ($f, $i) => [
            $i + 1, $f->codigo, $f->nombre, $f->unidad_medida, $f->unidades, $f->valor,
        ]);

        return (new ExcelExport)
            ->hoja('Por centro de costo', 'Consumo por centro de costo', $info, [
                ['#', 'entero'], ['Centro de costo', 'texto'], ['Departamento', 'texto'], ['Actas de entrega', 'entero'],
                ['Unidades', 'entero'], ['% unidades', 'porcentaje'], ['Valor estimado', 'pesos'],
            ], $filasDeptos, totales: [3 => $totales->actas, 4 => $totales->unidades, 6 => $totales->valor])
            ->hoja('Por mes', 'Consumo en el tiempo (por mes)', $info, [
                ['Mes', 'texto'], ['Actas de entrega', 'entero'], ['Unidades', 'entero'], ['Valor estimado', 'pesos'],
            ], $filasMeses, totales: [1 => $meses->sum('actas'), 2 => $meses->sum('unidades'), 3 => $meses->sum('valor')])
            ->hoja('Por producto', 'Consumo por producto', $info, [
                ['#', 'entero'], ['Código', 'texto'], ['Producto', 'texto'], ['Unidad', 'texto'],
                ['Cantidad', 'entero'], ['Valor estimado', 'pesos'],
            ], $filasProductos, totales: [4 => $productos->sum('unidades'), 5 => $productos->sum('valor')])
            ->descargar(ExcelExport::nombreArchivo('Reporte consumo'));
    }

    /** Proyección de stock según consumo reciente. */
    public static function proyeccion(Collection $filas, int $dias, array $info, array $estados): StreamedResponse
    {
        $info[] = "Ritmo de consumo: últimos {$dias} días (entregas a centros de costo menos anulaciones). Es una referencia.";

        $datos = $filas->map(fn ($f) => [
            $estados[$f->estado],
            $f->producto->codigo,
            $f->producto->nombre,
            $f->producto->categoria?->nombre,
            $f->producto->unidad_medida,
            $f->producto->stock_actual,
            $f->producto->stock_minimo,
            $f->consumo,
            $f->mensual,
            $f->estado === 'agotado' ? null : $f->dias_cobertura,
            $f->fecha_agotamiento,
            $f->dias_al_minimo,
        ]);

        return (new ExcelExport)
            ->hoja('Proyección', 'Proyección de stock', $info, [
                ['Cobertura', 'texto'], ['Código', 'texto'], ['Producto', 'texto'], ['Categoría', 'texto'], ['Unidad', 'texto'],
                ['Stock', 'entero'], ['Stock mínimo', 'entero'], ["Consumo {$dias} días", 'entero'], ['Promedio mensual', 'decimal'],
                ['Alcanza para (días)', 'entero'], ['Se agotaría el', 'fecha'], ['Llega al mínimo en (días)', 'entero'],
            ], $datos)
            ->descargar(ExcelExport::nombreArchivo('Proyeccion stock'));
    }

    /** Listado de reposición (productos en o bajo el stock mínimo). */
    public static function reposicion(Collection $productos, Collection $consumo, Collection $ultimoIngreso, int $dias, array $info): StreamedResponse
    {
        $info[] = 'Productos activos con stock igual o menor a su stock mínimo.';

        $datos = $productos->map(fn ($p) => [
            $p->agotado ? 'Agotado' : ($p->stock_actual < $p->stock_minimo ? 'Bajo mínimo' : 'En el mínimo'),
            $p->codigo,
            $p->nombre,
            $p->categoria?->nombre,
            $p->impresora_compatible,
            $p->unidad_medida,
            $p->stock_actual,
            $p->stock_minimo,
            $p->faltante,
            (int) ($consumo[$p->id] ?? 0),
            isset($ultimoIngreso[$p->id]) ? Date::parse($ultimoIngreso[$p->id]) : 'Nunca',
            null, // columna para que compras anote la cantidad a pedir
        ]);

        return (new ExcelExport)
            ->hoja('Reposición', 'Listado de reposición de stock', $info, [
                ['Estado', 'texto'], ['Código', 'texto'], ['Producto', 'texto'], ['Categoría', 'texto'],
                ['Impresora compatible', 'texto'], ['Unidad', 'texto'], ['Stock', 'entero'], ['Stock mínimo', 'entero'],
                ['Faltan para el mínimo', 'entero'], ["Consumo {$dias} días", 'entero'], ['Último ingreso', 'fecha'],
                ['Cantidad a pedir', 'entero'],
            ], $datos, totales: [8 => $productos->sum('faltante')])
            ->descargar(ExcelExport::nombreArchivo('Reposicion stock'));
    }
}
