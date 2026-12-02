<?php

namespace App\Services;

use App\Models\Movimiento;
use App\Models\Producto;
use App\Models\Salida;
use App\Models\Solicitud;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Informe mensual de consumo para jefatura: qué se entregó a cada departamento en un mes y cómo quedó el stock.
 *
 * El informe refleja lo que ocurrió DENTRO del mes, para que al generarlo de nuevo dé siempre lo mismo
 * (las actas tienen fecha automática, así que nadie registra movimientos en un mes ya pasado):
 *  - Entregas: actas de entrega con fecha en el mes que no estaban anuladas al cierre del mes.
 *    Si un acta se anula en un mes posterior, sigue apareciendo aquí (en este mes sí se entregó).
 *  - Anulaciones: actas anuladas DURANTE el mes (por la fecha de anulación). Si el acta era de un mes anterior,
 *    se descuenta del consumo de este mes; si era de este mismo mes, nunca sumó.
 *  - Stock: calculado desde el kardex por fecha (stock inicial + ingresos − entregas = stock al cierre).
 *  - Solicitudes: las recibidas en el mes y las que quedaron por entregar al cierre, con el estado que tenían
 *    AL CIERRE del mes (se reconstruye con las fechas de revisión, cancelación, cierre de saldo y las actas
 *    de entrega vigentes a esa fecha), así lo que ocurra después no cambia el informe.
 * (El valor se calcula pero el informe no lo muestra, a pedido de la jefatura.)
 *
 * Insumos y equipos van separados según el tipo de la categoría del producto («cuenta como insumo»): las secciones
 * de consumo y stock consideran solo INSUMOS; lo demás (computadores, celulares…) se informa aparte en `equipos`,
 * agrupado por tipo. Un acta que entregó ambos aparece en las dos partes, cada una con sus líneas.
 */
class InformeMensual
{
    public function generar(Carbon $mes): object
    {
        $inicio = $mes->copy()->startOfMonth();
        $fin = $mes->copy()->endOfMonth();

        $entregas = $this->entregasDelMes($inicio, $fin);
        $salidas = $this->soloTipo($entregas, 'insumo');
        $salidasEquipos = $this->soloTipo($entregas, 'equipo');
        $anteriorInicio = $inicio->copy()->subMonthNoOverflow()->startOfMonth();
        $anterior = $this->totales($this->soloTipo($this->entregasDelMes($anteriorInicio, $anteriorInicio->copy()->endOfMonth()), 'insumo'));

        $departamentos = $this->porCentro($salidas);

        // Actas anuladas DURANTE el mes (constancia). Las de meses anteriores se descuentan del consumo de este mes.
        $anuladas = Salida::query()
            ->where('estado', 'anulada')
            ->whereBetween('anulada_at', [$inicio, $fin])
            ->with(['departamento', 'detalles.producto.categoria', 'anuladaPor'])
            ->orderBy('anulada_at')->orderBy('id')
            ->get()
            ->each(fn (Salida $s) => $s->setAttribute('de_mes_anterior', $s->fecha->lt($inicio)));

        $totales = $this->totales($salidas);
        $totales->devuelto_meses_anteriores = (int) $anuladas->where('de_mes_anterior', true)->flatMap->detalles
            ->filter(fn ($d) => self::tipoDe($d->producto) === 'insumo')->sum('cantidad');
        $totales->consumo_neto = $totales->unidades - $totales->devuelto_meses_anteriores;

        // Consumo agrupado por Departamento (tabla areas: Salud, Educación…) con sus centros de costo debajo
        $porDepartamento = $departamentos
            ->groupBy(fn ($c) => $c->departamento->area_id ?? 0)
            ->map(fn (Collection $centros) => (object) [
                'departamento' => $centros->first()->departamento->area, // null = centros de costo sin departamento
                'centros' => $centros->values(),
                'actas' => $centros->sum(fn ($c) => $c->actas->count()),
                'unidades' => $centros->sum('unidades'),
            ])
            ->sortBy([['unidades', 'desc'], [fn ($a, $b) => strcmp($a->departamento->nombre ?? '~', $b->departamento->nombre ?? '~')]])
            ->values();

        $stockTodo = $this->stock($inicio, $fin);
        $stock = $stockTodo->filter(fn ($f) => self::tipoDe($f->producto) === 'insumo')->values();
        $stockEquipos = $stockTodo->filter(fn ($f) => self::tipoDe($f->producto) === 'equipo')->values();

        // Entregas del mes con solicitud y directas
        $conSolicitud = $salidas->whereNotNull('solicitud_id');
        $totales->actas_con_solicitud = $conSolicitud->count();
        $totales->unidades_con_solicitud = (int) $conSolicitud->flatMap->detalles->sum('cantidad');
        $totales->actas_directas = $totales->actas - $totales->actas_con_solicitud;
        $totales->unidades_directas = $totales->unidades - $totales->unidades_con_solicitud;

        return (object) [
            'mes' => $inicio,
            'inicio' => $inicio,
            'fin' => $fin,
            'totales' => $totales,
            'anterior' => $anterior,
            'departamentos' => $departamentos, // por centro de costo (tabla departamentos)
            'porDepartamento' => $porDepartamento,
            'productos' => $this->agruparProductos($salidas),
            'actasAnuladas' => $anuladas,
            'anuladas' => $anuladas->count(),
            'solicitudes' => $this->solicitudes($inicio, $fin, $stockTodo),
            'stock' => $stock,
            'stockTotales' => $this->stockTotales($stock),
            // Equipos y otros artículos (computadores, impresoras, celulares…): sección aparte
            'equipos' => (object) [
                'centros' => $this->porCentro($salidasEquipos),
                'productos' => $this->agruparProductos($salidasEquipos),
                'totales' => $this->totales($salidasEquipos),
                'stock' => $stockEquipos,
                'stockTotales' => $this->stockTotales($stockEquipos),
                'porTipo' => $this->agruparProductos($salidasEquipos)
                    ->groupBy(fn ($p) => $p->producto->categoria?->tipoCategoria?->nombre ?? 'Sin tipo')
                    ->map(fn (Collection $g, $tipo) => (object) ['tipo' => $tipo, 'productos' => $g->count(), 'unidades' => $g->sum('cantidad')])
                    ->sortBy([['unidades', 'desc'], ['tipo', 'asc']])
                    ->values(),
                'hay' => $salidasEquipos->isNotEmpty() || $stockEquipos->isNotEmpty(),
            ],
        ];
    }

    /** 'insumo' si el tipo de su categoría cuenta como insumo (o no tiene tipo); si no, 'equipo' (se informa aparte). */
    public static function tipoDe($producto): string
    {
        return ($producto?->categoria?->esInsumo() ?? true) ? 'insumo' : 'equipo';
    }

    /** Copia de las actas solo con las líneas del tipo pedido; las que no tienen ninguna quedan fuera. */
    private function soloTipo(Collection $salidas, string $tipo): Collection
    {
        return $salidas
            ->map(fn (Salida $s) => (clone $s)->setRelation('detalles',
                $s->detalles->filter(fn ($d) => self::tipoDe($d->producto) === $tipo)->values()))
            ->filter(fn (Salida $s) => $s->detalles->isNotEmpty())
            ->values();
    }

    /** Entregas agrupadas por centro de costo, de mayor a menor cantidad. */
    private function porCentro(Collection $salidas): Collection
    {
        return $salidas
            ->groupBy('departamento_id')
            ->map(function (Collection $actas) {
                $productos = $this->agruparProductos($actas);

                return (object) [
                    'departamento' => $actas->first()->departamento,
                    'actas' => $actas->sortBy([['fecha', 'asc'], ['id', 'asc']])->values(),
                    'productos' => $productos,
                    'unidades' => $productos->sum('cantidad'),
                    'valor' => $productos->sum('valor'),
                ];
            })
            ->sortBy([['unidades', 'desc'], [fn ($a, $b) => strcmp($a->departamento->nombre, $b->departamento->nombre)]])
            ->values();
    }

    private function stockTotales(Collection $stock): object
    {
        return (object) [
            'inicial' => $stock->sum('inicial'),
            'ingresos' => $stock->sum('ingresos'),
            'entregas' => $stock->sum('entregas'),
            'cierre' => $stock->sum('cierre'),
            'bajo_minimo' => $stock->where('estado', 'bajo_minimo')->count(),
            'agotados' => $stock->where('estado', 'agotado')->count(),
        ];
    }

    /**
     * Estado que tenía el acta al cierre del mes (si se anuló después, en ese momento no estaba anulada).
     */
    public static function estadoAlCierre(Salida $acta, Carbon $fin): string
    {
        if ($acta->estaAnulada() && $acta->anulada_at && $acta->anulada_at->gt($fin)) {
            return $acta->archivo_firmado ? 'Firmada' : 'Pendiente de firma';
        }

        return $acta->estado_texto;
    }

    /** Actas de entrega con fecha en el período que NO estaban anuladas al cierre del período. */
    private function entregasDelMes(Carbon $inicio, Carbon $fin): Collection
    {
        return Salida::query()
            ->whereBetween('fecha', [$inicio, $fin])
            ->where(fn (Builder $q) => $q->where('estado', '!=', 'anulada')->orWhere('anulada_at', '>', $fin))
            ->with(['departamento', 'detalles.producto.categoria', 'solicitud'])
            ->orderBy('fecha')->orderBy('id')
            ->get();
    }

    /**
     * Solicitudes del mes (recibidas en el mes) y lo que quedó por entregar al cierre (de cualquier mes),
     * con el estado que tenían al cierre del mes.
     */
    private function solicitudes(Carbon $inicio, Carbon $fin, Collection $stock): object
    {
        // Candidatas: recibidas en el mes, o que al cierre pudieron seguir abiertas (algo les pasó después del cierre
        // o siguen abiertas hoy). Una solicitud cuyo último evento fue antes del cierre ya estaba cerrada en esa fecha.
        $candidatas = Solicitud::query()
            ->where('fecha', '<=', $fin)
            ->where(fn (Builder $q) => $q
                ->where('fecha', '>=', $inicio)
                ->orWhereIn('estado', ['pendiente', 'aprobada', 'parcial'])
                ->orWhere('revisada_at', '>', $fin)
                ->orWhere('cancelada_at', '>', $fin)
                ->orWhere('saldo_cerrado_at', '>', $fin)
                ->orWhereHas('salidas', fn ($s) => $s->where('fecha', '>', $fin)))
            ->with(['departamento', 'detalles.producto.categoria', 'salidas.detalles'])
            ->orderBy('fecha')->orderBy('id')
            ->get()
            ->map(fn (Solicitud $s) => $this->solicitudAlCierre($s, $fin));

        $delMes = $candidatas->filter(fn ($f) => $f->solicitud->fecha->gte($inicio))->values();
        $abiertas = $candidatas->filter(fn ($f) => in_array($f->estado, ['pendiente', 'aprobada', 'parcial'], true))->values();
        $porEntregar = $abiertas->filter(fn ($f) => $f->estado !== 'pendiente');

        $promedio = fn (Collection $dias) => $dias->isEmpty() ? null : round($dias->avg(), 1);

        // Lo aprobado que quedó sin entregar al cierre, por producto (para planificar compras)
        $stockCierre = $stock->keyBy(fn ($f) => $f->producto->id);
        $pendientePorProducto = $porEntregar
            ->flatMap(fn ($f) => $f->lineas->filter(fn ($l) => $l->saldo > 0)->map(fn ($l) => (object) ['linea' => $l, 'folio' => $f->solicitud->folio]))
            ->groupBy(fn ($x) => $x->linea->producto->id)
            ->map(fn (Collection $g) => (object) [
                'producto' => $g->first()->linea->producto,
                'saldo' => $g->sum(fn ($x) => $x->linea->saldo),
                'solicitudes' => $g->pluck('folio')->unique()->values()->all(),
                'stock_cierre' => (int) ($stockCierre->get($g->first()->linea->producto->id)?->cierre ?? 0),
            ])
            ->sortBy([['saldo', 'desc'], [fn ($a, $b) => strcmp($a->producto->nombre, $b->producto->nombre)]])
            ->values();

        // Lo pedido / aprobado / entregado de las solicitudes del mes, por centro de costo (agrupado por Departamento)
        $porCentro = $delMes
            ->groupBy(fn ($f) => $f->solicitud->departamento_id)
            ->map(fn (Collection $g) => (object) [
                'centro' => $g->first()->solicitud->departamento,
                'solicitudes' => $g->count(),
                'pedido' => $g->sum('pedido'),
                'aprobado' => $g->sum('aprobado'),
                'entregado' => $g->sum('entregado'),
            ])
            ->sortBy([
                [fn ($a, $b) => strcmp($a->centro->area?->nombre ?? '~', $b->centro->area?->nombre ?? '~')],
                [fn ($a, $b) => strcmp($a->centro->nombre, $b->centro->nombre)],
            ])
            ->values();

        return (object) [
            'delMes' => $delMes,
            'porEstado' => collect(Solicitud::ESTADOS)->map(fn ($texto, $estado) => $delMes->where('estado', $estado)->count()),
            'recibidas' => $delMes->count(),
            'pedido' => $delMes->sum('pedido'),
            'aprobado' => $delMes->sum('aprobado'),
            'entregado' => $delMes->sum('entregado'),
            'dias_revision' => $promedio($delMes->pluck('dias_revision')->filter(fn ($d) => $d !== null)),
            'dias_respuesta' => $promedio($delMes->pluck('dias_respuesta')->filter(fn ($d) => $d !== null)),
            'porCentro' => $porCentro,
            'abiertas' => $abiertas,                 // pendientes de revisar o por entregar al cierre (de cualquier mes)
            'pendientes_revision' => $abiertas->where('estado', 'pendiente')->count(),
            'por_entregar' => $porEntregar->count(),
            'pendientePorProducto' => $pendientePorProducto,
        ];
    }

    /** Estado, cantidades y actas de una solicitud tal como estaban al cierre del período. */
    public static function solicitudAlCierre(Solicitud $s, Carbon $fin): object
    {
        // Actas de entrega emitidas hasta el cierre que no estaban anuladas en esa fecha
        $actas = $s->salidas
            ->filter(fn (Salida $a) => $a->fecha->lte($fin) && (! $a->estaAnulada() || $a->anulada_at?->gt($fin)))
            ->sortBy('fecha')->values();
        $entregadoPorProducto = $actas->flatMap->detalles->groupBy('producto_id')->map->sum('cantidad');

        $revisada = $s->revisada_at && $s->revisada_at->lte($fin);
        $aprobada = $revisada && $s->estado !== 'rechazada';

        $lineas = $s->detalles->map(fn ($d) => (object) [
            'producto' => $d->producto,
            'pedido' => $d->cantidad_solicitada,
            'aprobado' => $aprobada ? (int) $d->cantidad_aprobada : null,
            'entregado' => (int) ($entregadoPorProducto[$d->producto_id] ?? 0),
            'saldo' => $aprobada ? max(0, (int) $d->cantidad_aprobada - (int) ($entregadoPorProducto[$d->producto_id] ?? 0)) : 0,
        ]);

        $estado = match (true) {
            $s->cancelada_at !== null && $s->cancelada_at->lte($fin) => 'cancelada',
            ! $revisada => 'pendiente',
            ! $aprobada => 'rechazada',
            $lineas->sum('saldo') === 0 => 'entregada',
            $s->saldo_cerrado_at !== null && $s->saldo_cerrado_at->lte($fin) => 'cerrada',
            $lineas->sum('entregado') === 0 => 'aprobada',
            default => 'parcial',
        };

        return (object) [
            'solicitud' => $s,
            'estado' => $estado,
            'lineas' => $lineas,
            'pedido' => (int) $lineas->sum('pedido'),
            'aprobado' => $aprobada ? (int) $lineas->sum('aprobado') : 0,
            'entregado' => (int) $lineas->sum('entregado'),
            'saldo' => $estado === 'cerrada' ? 0 : (int) $lineas->sum('saldo'),
            'actas' => $actas->pluck('folio')->all(),
            'dias_revision' => $revisada ? round($s->fecha->diffInMinutes($s->revisada_at) / 1440, 1) : null,
            'dias_respuesta' => $actas->isNotEmpty() ? round($s->fecha->diffInMinutes($actas->first()->fecha) / 1440, 1) : null,
        ];
    }

    /**
     * Stock por producto desde el kardex: inicial (antes del mes), ingresos y entregas del mes (netos de
     * anulaciones hechas en el mes, igual que el kardex) y stock al cierre.
     */
    private function stock(Carbon $inicio, Carbon $fin): Collection
    {
        $mov = Movimiento::query()
            ->where('fecha', '<=', $fin)
            ->select('producto_id')
            ->selectRaw('COALESCE(SUM(CASE WHEN fecha < ? THEN cantidad ELSE 0 END), 0) AS inicial', [$inicio])
            ->selectRaw("COALESCE(SUM(CASE WHEN fecha >= ? AND (tipo = 'entrada' OR (tipo = 'anulacion' AND cantidad < 0)) THEN cantidad ELSE 0 END), 0) AS ingresos", [$inicio])
            ->selectRaw("COALESCE(SUM(CASE WHEN fecha >= ? AND (tipo = 'salida' OR (tipo = 'anulacion' AND cantidad > 0)) THEN -cantidad ELSE 0 END), 0) AS entregas", [$inicio])
            ->selectRaw('COUNT(CASE WHEN fecha >= ? THEN 1 END) AS movimientos_mes', [$inicio])
            ->groupBy('producto_id')
            ->get()
            ->keyBy('producto_id');

        // Productos que existían al cierre del mes (o que ya tenían movimientos en esa fecha)
        return Producto::query()
            ->with('categoria')
            ->where(fn ($q) => $q->where('created_at', '<=', $fin)->orWhereIn('id', $mov->keys()))
            ->get()
            ->map(function (Producto $p) use ($mov) {
                $m = $mov->get($p->id);
                $inicial = (int) ($m->inicial ?? 0);
                $ingresos = (int) ($m->ingresos ?? 0);
                $entregas = (int) ($m->entregas ?? 0);
                $cierre = $inicial + $ingresos - $entregas;

                return (object) [
                    'producto' => $p,
                    'inicial' => $inicial,
                    'ingresos' => $ingresos,
                    'entregas' => $entregas,
                    'cierre' => $cierre,
                    'movimientos' => (int) ($m->movimientos_mes ?? 0),
                    'estado' => match (true) {
                        $cierre <= 0 && $p->stock_minimo > 0 => 'agotado',
                        $p->stock_minimo > 0 && $cierre <= $p->stock_minimo => 'bajo_minimo',
                        default => 'ok',
                    },
                ];
            })
            // Productos activos, o inactivos que aún tenían stock o movimiento en el mes
            ->filter(fn ($f) => $f->producto->activo || $f->inicial !== 0 || $f->cierre !== 0 || $f->movimientos > 0)
            // Pedido 2026-11-30: de menor a mayor stock al cierre (lo agotado y escaso primero); empate por nombre
            ->sortBy([
                ['cierre', 'asc'],
                [fn ($a, $b) => strcmp($a->producto->nombre, $b->producto->nombre)],
            ])
            ->values();
    }

    /** Suma cantidades por producto e indica con qué actas se entregó, de mayor a menor cantidad. */
    private function agruparProductos(Collection $actas): Collection
    {
        return $actas
            // El folio del acta lleva entre paréntesis la solicitud que despachó, si la hay
            ->flatMap(fn (Salida $s) => $s->detalles->map(fn ($d) => ['detalle' => $d,
                'folio' => $s->folio.($s->solicitud ? " ({$s->solicitud->folio})" : '')]))
            ->groupBy(fn ($l) => $l['detalle']->producto_id)
            ->map(function (Collection $lineas) {
                $detalles = $lineas->pluck('detalle');

                return (object) [
                    'producto' => $detalles->first()->producto,
                    'cantidad' => (int) $detalles->sum('cantidad'),
                    'valor' => (float) $detalles->sum(fn ($d) => $d->precio_unitario !== null ? $d->cantidad * $d->precio_unitario : 0),
                    'folios' => $lineas->pluck('folio')->unique()->sort()->values()->all(),
                ];
            })
            ->sortBy([['cantidad', 'desc'], [fn ($a, $b) => strcmp($a->producto->nombre, $b->producto->nombre)]])
            ->values();
    }

    private function totales(Collection $salidas): object
    {
        $detalles = $salidas->flatMap->detalles;

        return (object) [
            'actas' => $salidas->count(),
            'departamentos' => $salidas->pluck('departamento_id')->unique()->count(),
            'productos' => $detalles->pluck('producto_id')->unique()->count(),
            'unidades' => (int) $detalles->sum('cantidad'),
            'valor' => (float) $detalles->sum(fn ($d) => $d->precio_unitario !== null ? $d->cantidad * $d->precio_unitario : 0),
            'unidades_sin_precio' => (int) $detalles->whereNull('precio_unitario')->sum('cantidad'),
        ];
    }
}
