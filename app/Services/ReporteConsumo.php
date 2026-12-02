<?php

namespace App\Services;

use App\Models\Producto;
use App\Models\TipoCategoria;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cálculos de consumo para reportes y dashboard (Paso 8).
 *
 * Consumo = lo entregado a departamentos menos lo devuelto por actas de entrega anuladas.
 * Se calcula desde el kardex (movimientos con departamento): salidas (cantidad negativa)
 * y sus anulaciones (positiva), por eso unidades = -SUM(cantidad).
 * El valor usa el precio de referencia congelado en salida_detalles al momento de la entrega;
 * los productos sin precio suman unidades pero no valor.
 */
class ReporteConsumo
{
    /**
     * tipo: 'insumo' (tipos que cuentan como insumo) | 'otros' | id de un tipo de categoría; null o 'todos' = sin filtrar.
     *
     * @param  array{desde?:string|null,hasta?:string|null,tipo?:string|null,categoria_id?:int|null,producto_id?:int|null,departamento_id?:int|null}  $filtros
     */
    public function base(array $filtros): Builder
    {
        return DB::table('movimientos as m')
            ->join('productos as p', 'p.id', '=', 'm.producto_id')
            ->leftJoin('salida_detalles as sd', function ($j) {
                $j->on('sd.salida_id', '=', 'm.documento_id')
                    ->on('sd.producto_id', '=', 'm.producto_id')
                    ->where('m.documento_type', '=', 'salida');
            })
            ->leftJoin('salidas as s', function ($j) {
                $j->on('s.id', '=', 'm.documento_id')->where('m.documento_type', '=', 'salida');
            })
            ->whereNotNull('m.departamento_id')
            ->when($filtros['desde'] ?? null, fn ($q, $d) => $q->where('m.fecha', '>=', Carbon::parse($d)->startOfDay()))
            ->when($filtros['hasta'] ?? null, fn ($q, $h) => $q->where('m.fecha', '<=', Carbon::parse($h)->endOfDay()))
            ->when(TipoCategoria::categoriasDelFiltro($filtros['tipo'] ?? null), fn ($q, $categorias) => $q->whereIn('p.categoria_id', $categorias))
            ->when($filtros['categoria_id'] ?? null, fn ($q, $id) => $q->where('p.categoria_id', $id))
            ->when($filtros['producto_id'] ?? null, fn ($q, $id) => $q->where('m.producto_id', $id))
            ->when($filtros['departamento_id'] ?? null, fn ($q, $id) => $q->where('m.departamento_id', $id));
    }

    /** Columnas agregadas comunes. */
    private function agregados(Builder $q): Builder
    {
        return $q->selectRaw('COALESCE(-SUM(m.cantidad), 0) AS unidades')
            ->selectRaw('COALESCE(-SUM(m.cantidad * sd.precio_unitario), 0) AS valor')
            ->selectRaw("COUNT(DISTINCT CASE WHEN m.tipo = 'salida' AND s.estado <> 'anulada' THEN m.documento_id END) AS actas");
    }

    /** Totales del período: unidades, valor, actas, departamentos atendidos, unidades sin precio. */
    public function totales(array $filtros): object
    {
        $fila = $this->agregados($this->base($filtros))
            ->selectRaw('COUNT(DISTINCT m.departamento_id) AS departamentos')
            ->selectRaw('COALESCE(-SUM(CASE WHEN sd.precio_unitario IS NULL THEN m.cantidad ELSE 0 END), 0) AS unidades_sin_precio')
            ->first();

        return (object) [
            'unidades' => (int) $fila->unidades,
            'valor' => (float) $fila->valor,
            'actas' => (int) $fila->actas,
            'departamentos' => (int) $fila->departamentos,
            'unidades_sin_precio' => (int) $fila->unidades_sin_precio,
        ];
    }

    /** Ranking de departamentos (mayor consumo primero). */
    public function porDepartamento(array $filtros, string $orden = 'unidades', ?int $limite = null): Collection
    {
        return $this->agregados($this->base($filtros))
            ->join('departamentos as d', 'd.id', '=', 'm.departamento_id')
            ->leftJoin('areas as ar', 'ar.id', '=', 'd.area_id')
            ->addSelect('d.id', 'd.nombre', 'ar.nombre as area')
            ->groupBy('d.id', 'd.nombre', 'ar.nombre')
            ->havingRaw('-SUM(m.cantidad) <> 0')
            ->orderByDesc($orden === 'valor' ? 'valor' : 'unidades')
            ->orderBy('d.nombre')
            ->when($limite, fn ($q, $l) => $q->limit($l))
            ->get()
            ->map(fn ($f) => $this->normalizar($f));
    }

    /** Ranking de productos más consumidos. */
    public function porProducto(array $filtros, string $orden = 'unidades', ?int $limite = null): Collection
    {
        return $this->agregados($this->base($filtros))
            ->addSelect('p.id', 'p.codigo', 'p.nombre', 'p.unidad_medida')
            ->groupBy('p.id', 'p.codigo', 'p.nombre', 'p.unidad_medida')
            ->havingRaw('-SUM(m.cantidad) <> 0')
            ->orderByDesc($orden === 'valor' ? 'valor' : 'unidades')
            ->orderBy('p.nombre')
            ->when($limite, fn ($q, $l) => $q->limit($l))
            ->get()
            ->map(fn ($f) => $this->normalizar($f));
    }

    /**
     * Consumo por mes entre dos fechas, incluyendo los meses sin consumo (en 0).
     *
     * @return Collection<int, object{mes:string, etiqueta:string, unidades:int, valor:float, actas:int}>
     */
    public function porMes(array $filtros, Carbon $desde, Carbon $hasta): Collection
    {
        $expresionMes = DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', m.fecha)"
            : "DATE_FORMAT(m.fecha, '%Y-%m')";

        $datos = $this->agregados($this->base($filtros))
            ->selectRaw("{$expresionMes} AS mes")
            ->groupByRaw($expresionMes)
            ->get()
            ->keyBy('mes');

        $meses = collect();
        for ($mes = $desde->copy()->startOfMonth(); $mes->lte($hasta); $mes->addMonth()) {
            $clave = $mes->format('Y-m');
            $fila = $datos[$clave] ?? null;
            $meses->push((object) [
                'mes' => $clave,
                'etiqueta' => ucfirst($mes->translatedFormat('M Y')),
                'unidades' => (int) ($fila->unidades ?? 0),
                'valor' => (float) ($fila->valor ?? 0),
                'actas' => (int) ($fila->actas ?? 0),
            ]);
        }

        return $meses;
    }

    /**
     * Proyección de stock según el consumo de los últimos $dias días.
     *
     * @return Collection<int, object>
     */
    public function proyeccion(int $dias = 90, ?int $categoriaId = null, ?string $tipo = null): Collection
    {
        $desde = now()->subDays($dias)->startOfDay();

        $consumo = $this->base(['desde' => $desde->toDateString(), 'categoria_id' => $categoriaId, 'tipo' => $tipo])
            ->groupBy('m.producto_id')
            ->selectRaw('m.producto_id, -SUM(m.cantidad) AS unidades')
            ->pluck('unidades', 'm.producto_id');

        return Producto::activos()
            ->with('categoria')
            ->when($categoriaId, fn ($q, $id) => $q->where('categoria_id', $id))
            ->when(TipoCategoria::categoriasDelFiltro($tipo), fn ($q, $categorias) => $q->whereIn('categoria_id', $categorias))
            ->orderBy('nombre')
            ->get()
            ->map(function (Producto $p) use ($consumo, $dias) {
                $total = max(0, (int) ($consumo[$p->id] ?? 0));
                $diario = $total / $dias;
                $diasCobertura = $diario > 0 ? (int) floor($p->stock_actual / $diario) : null;
                $diasAlMinimo = $diario > 0 && $p->stock_minimo > 0
                    ? (int) max(0, floor(($p->stock_actual - $p->stock_minimo) / $diario))
                    : null;

                $estado = match (true) {
                    $p->stock_actual <= 0 => 'agotado',
                    $diasCobertura === null => 'sin_consumo',
                    $diasCobertura < 30 => 'critico',
                    $diasCobertura < 60 => 'atencion',
                    default => 'ok',
                };

                return (object) [
                    'producto' => $p,
                    'consumo' => $total,
                    'mensual' => round($diario * 30, 1),
                    'dias_cobertura' => $diasCobertura,
                    'fecha_agotamiento' => $diasCobertura !== null && $p->stock_actual > 0 ? now()->addDays($diasCobertura) : null,
                    'dias_al_minimo' => $diasAlMinimo,
                    'estado' => $estado,
                ];
            })
            ->sortBy(fn ($f) => [
                ['agotado' => 0, 'critico' => 1, 'atencion' => 2, 'ok' => 3, 'sin_consumo' => 4][$f->estado],
                $f->dias_cobertura ?? PHP_INT_MAX,
                $f->producto->nombre,
            ])
            ->values();
    }

    private function normalizar(object $f): object
    {
        $f->unidades = (int) $f->unidades;
        $f->valor = (float) $f->valor;
        $f->actas = (int) $f->actas;

        return $f;
    }
}
