<?php

namespace App\Exports;

use App\Services\InformeMensual;
use App\Support\ExcelExport;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Informe mensual de consumo en Excel: resumen, detalle por departamento, por producto y actas. */
class InformeMensualExport
{
    public static function descargar(object $informe): StreamedResponse
    {
        $t = $informe->totales;
        $nombreMes = ucfirst($informe->mes->translatedFormat('F Y'));
        $info = [
            "Mes: {$nombreMes} (del {$informe->inicio->format('d-m-Y')} al {$informe->fin->format('d-m-Y')})",
            sprintf('Totales: %s actas · %s centros de costo · %s unidades',
                $t->actas, $t->departamentos, number_format($t->unidades, 0, ',', '.')),
            'Consumo y stock: solo insumos (los equipos y otros artículos van en la hoja Equipos).',
            'Entregas: actas del mes no anuladas al cierre del mes'.($informe->anuladas ? "; {$informe->anuladas} acta(s) anulada(s) en el mes en la hoja Anuladas" : '').'.',
        ];
        $so = $informe->solicitudes;
        $info[] = sprintf('Entregas con solicitud: %d acta(s) · directas: %d · Solicitudes recibidas en el mes: %d',
            $t->actas_con_solicitud, $t->actas_directas, $so->recibidas);
        if ($t->devuelto_meses_anteriores > 0) {
            $info[] = "Devuelto por anulación de actas de meses anteriores: {$t->devuelto_meses_anteriores} · Consumo neto del mes: {$t->consumo_neto}";
        }

        $resumen = $informe->departamentos->map(fn ($d, $i) => [
            $i + 1, $d->departamento->nombre, $d->departamento->area?->nombre, $d->actas->count(),
            $d->actas->pluck('folio')->join(', '), $d->unidades,
            $t->unidades ? round($d->unidades / $t->unidades * 100, 1) : 0,
        ]);

        $detalle = $informe->departamentos->flatMap(fn ($d) => $d->productos->map(fn ($p) => [
            $d->departamento->nombre, $p->producto->codigo, $p->producto->nombre, $p->producto->categoria?->nombre,
            $p->producto->unidad_medida, $p->cantidad, implode(', ', $p->folios),
        ]));

        $porDepartamento = $informe->porDepartamento->flatMap(fn ($g) => collect([[
            $g->departamento?->nombre ?? 'Sin departamento asignado', '(total del departamento)', $g->actas, $g->unidades,
            $t->unidades ? round($g->unidades / $t->unidades * 100, 1) : 0,
        ]])->concat($g->centros->map(fn ($c) => [
            $g->departamento?->nombre ?? 'Sin departamento asignado', $c->departamento->nombre, $c->actas->count(), $c->unidades,
            $t->unidades ? round($c->unidades / $t->unidades * 100, 1) : 0,
        ])));

        $productos = $informe->productos->map(fn ($p, $i) => [
            $i + 1, $p->producto->codigo, $p->producto->nombre, $p->producto->categoria?->nombre,
            $p->producto->unidad_medida, $p->cantidad, implode(', ', $p->folios),
        ]);

        $actas = $informe->departamentos->flatMap(fn ($d) => $d->actas->flatMap(fn ($s) => $s->detalles->map(fn ($det) => [
            $s->folio, $s->solicitud?->folio, $s->fecha, $d->departamento->nombre, $s->recibido_por_nombre, InformeMensual::estadoAlCierre($s, $informe->fin),
            $det->producto->codigo, $det->producto->nombre, $det->cantidad,
        ])));

        $solicitudes = $so->delMes->flatMap(fn ($f) => $f->lineas->map(fn ($l) => [
            $f->solicitud->folio, $f->solicitud->fecha, $f->solicitud->departamento->area?->nombre, $f->solicitud->departamento->nombre,
            $f->solicitud->solicitante_nombre, $f->solicitud->medio_texto, \App\Models\Solicitud::ESTADOS[$f->estado],
            $l->producto->codigo, $l->producto->nombre, $l->pedido, $l->aprobado, $l->entregado, implode(', ', $f->actas),
        ]));

        $porEntregar = $so->pendientePorProducto->map(fn ($p) => [
            $p->producto->codigo, $p->producto->nombre, $p->producto->unidad_medida, $p->saldo, $p->stock_cierre, implode(', ', $p->solicitudes),
        ]);

        $estados = ['ok' => 'OK', 'bajo_minimo' => 'Bajo mínimo', 'agotado' => 'Agotado'];
        $stock = $informe->stock->map(fn ($s) => [
            $s->producto->codigo, $s->producto->nombre, $s->producto->categoria?->nombre, $s->producto->unidad_medida,
            $s->inicial, $s->ingresos, $s->entregas, $s->cierre, $s->producto->stock_minimo, $estados[$s->estado],
        ]);
        $st = $informe->stockTotales;

        $anuladas = $informe->actasAnuladas->flatMap(fn ($s) => $s->detalles->map(fn ($det) => [
            $s->folio, $s->fecha, $s->de_mes_anterior ? 'Mes anterior (se descuenta)' : 'Este mes (no suma)',
            $s->departamento->nombre, $s->recibido_por_nombre,
            $det->producto->codigo, $det->producto->nombre, $det->cantidad,
            $s->anulada_at, $s->anuladaPor?->name, $s->motivo_anulacion,
        ]));

        $excel = (new ExcelExport)
            ->hoja('Resumen', "Informe mensual de consumo · {$nombreMes}", $info, [
                ['#', 'entero'], ['Centro de costo', 'texto'], ['Departamento', 'texto'], ['Actas', 'entero'],
                ['N° de actas', 'texto'], ['Unidades', 'entero'], ['% del total', 'porcentaje'],
            ], $resumen, totales: [3 => $t->actas, 5 => $t->unidades])
            ->hoja('Por departamento', "Consumo por departamento · {$nombreMes}", $info, [
                ['Departamento', 'texto'], ['Centro de costo', 'texto'], ['Actas', 'entero'], ['Unidades', 'entero'], ['% del total', 'porcentaje'],
            ], $porDepartamento, totales: [2 => $t->actas, 3 => $t->unidades])
            ->hoja('Por centro de costo', "Insumos entregados a cada centro de costo · {$nombreMes}", $info, [
                ['Centro de costo', 'texto'], ['Código', 'texto'], ['Producto', 'texto'], ['Categoría', 'texto'],
                ['Unidad', 'texto'], ['Cantidad', 'entero'], ['Entregado con acta(s)', 'texto'],
            ], $detalle, totales: [5 => $t->unidades])
            ->hoja('Por producto', "Total del mes por producto · {$nombreMes}", $info, [
                ['#', 'entero'], ['Código', 'texto'], ['Producto', 'texto'], ['Categoría', 'texto'],
                ['Unidad', 'texto'], ['Cantidad', 'entero'], ['Entregado con acta(s)', 'texto'],
            ], $productos, totales: [5 => $t->unidades])
            ->hoja('Actas', "Actas de entrega del mes · {$nombreMes}", $info, [
                ['Folio', 'texto'], ['Solicitud', 'texto'], ['Fecha', 'fecha_hora'], ['Centro de costo', 'texto'], ['Recibió', 'texto'],
                ['Estado', 'texto'], ['Código', 'texto'], ['Producto', 'texto'], ['Cantidad', 'entero'],
            ], $actas)
            ->hoja('Solicitudes', "Solicitudes de insumos del mes · {$nombreMes}", [
                ...$info,
                "Solicitudes recibidas en el mes con el estado que tenían al cierre del {$informe->fin->format('d-m-Y')}.",
            ], [
                ['Solicitud', 'texto'], ['Fecha', 'fecha_hora'], ['Departamento', 'texto'], ['Centro de costo', 'texto'],
                ['Solicitante', 'texto'], ['Medio', 'texto'], ['Estado al cierre', 'texto'], ['Código', 'texto'], ['Producto', 'texto'],
                ['Pedido', 'entero'], ['Aprobado', 'entero'], ['Entregado', 'entero'], ['Actas de entrega', 'texto'],
            ], $solicitudes, totales: [9 => $so->pedido, 10 => $so->aprobado, 11 => $so->entregado])
            ->hoja('Por entregar', "Aprobado y no entregado al cierre · {$nombreMes}", [
                ...$info,
                'Lo aprobado que quedó sin entregar al cierre del mes, de solicitudes de este mes y de meses anteriores.',
            ], [
                ['Código', 'texto'], ['Producto', 'texto'], ['Unidad', 'texto'], ['Por entregar', 'entero'],
                ['Stock al cierre', 'entero'], ['Solicitudes', 'texto'],
            ], $porEntregar, totales: [3 => $so->pendientePorProducto->sum('saldo')])
            ->hoja('Stock', "Movimiento de stock del mes · {$nombreMes}", [
                ...$info,
                "Stock al inicio + ingresos − entregas = stock al cierre del {$informe->fin->format('d-m-Y')} (según kardex; ingresos y entregas netos de anulaciones del mes).",
            ], [
                ['Código', 'texto'], ['Producto', 'texto'], ['Categoría', 'texto'], ['Unidad', 'texto'],
                ['Stock inicio', 'entero'], ['Ingresos', 'entero'], ['Entregas', 'entero'], ['Stock cierre', 'entero'],
                ['Mínimo', 'entero'], ['Estado', 'texto'],
            ], $stock, totales: [4 => $st->inicial, 5 => $st->ingresos, 6 => $st->entregas, 7 => $st->cierre])
            ->hoja('Anuladas', "Actas anuladas en el mes · {$nombreMes}", [
                ...$info,
                'Se informan para dejar constancia (el stock fue revertido al anularlas). Un acta de este mes no suma; una de un mes anterior se descuenta del consumo de este mes.',
            ], [
                ['Folio', 'texto'], ['Fecha', 'fecha_hora'], ['Acta de', 'texto'], ['Centro de costo', 'texto'], ['Recibió', 'texto'],
                ['Código', 'texto'], ['Producto', 'texto'], ['Cantidad', 'entero'],
                ['Anulada el', 'fecha_hora'], ['Anulada por', 'texto'], ['Motivo', 'texto'],
            ], $anuladas);

        // Equipos y otros artículos: aparte, no se suman al consumo de insumos
        $eq = $informe->equipos;
        if ($eq->hay) {
            $equipos = $eq->centros->flatMap(fn ($c) => $c->productos->map(fn ($p) => [
                $c->departamento->area?->nombre, $c->departamento->nombre, $p->producto->categoria?->tipoCategoria?->nombre,
                $p->producto->codigo, $p->producto->nombre,
                $p->producto->categoria?->nombre, $p->producto->unidad_medida, $p->cantidad, implode(', ', $p->folios),
            ]));
            $excel->hoja('Equipos', "Equipos y otros artículos entregados · {$nombreMes}", [
                ...$info,
                'Artículos de tipos que no cuentan como insumo (computadores, celulares, etc.). No se suman al consumo de las otras hojas.',
            ], [
                ['Departamento', 'texto'], ['Centro de costo', 'texto'], ['Tipo', 'texto'], ['Código', 'texto'], ['Artículo', 'texto'],
                ['Categoría', 'texto'], ['Unidad', 'texto'], ['Cantidad', 'entero'], ['Entregado con acta(s)', 'texto'],
            ], $equipos, totales: [7 => $eq->totales->unidades]);

            $est = $eq->stockTotales;
            $excel->hoja('Stock equipos', "Movimiento de stock de equipos y otros · {$nombreMes}", [
                ...$info,
                "Stock al inicio + ingresos − entregas = stock al cierre del {$informe->fin->format('d-m-Y')} (según kardex).",
            ], [
                ['Tipo', 'texto'], ['Código', 'texto'], ['Artículo', 'texto'], ['Categoría', 'texto'], ['Unidad', 'texto'],
                ['Stock inicio', 'entero'], ['Ingresos', 'entero'], ['Entregas', 'entero'], ['Stock cierre', 'entero'],
            ], $eq->stock->map(fn ($s) => [
                $s->producto->categoria?->tipoCategoria?->nombre, $s->producto->codigo, $s->producto->nombre, $s->producto->categoria?->nombre, $s->producto->unidad_medida,
                $s->inicial, $s->ingresos, $s->entregas, $s->cierre,
            ]), totales: [5 => $est->inicial, 6 => $est->ingresos, 7 => $est->entregas, 8 => $est->cierre]);
        }

        return $excel->descargar(ExcelExport::nombreArchivo('Informe consumo '.$informe->mes->format('Y-m')));
    }
}
