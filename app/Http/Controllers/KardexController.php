<?php

namespace App\Http\Controllers;

use App\Exports\KardexExport;
use App\Models\Categoria;
use App\Models\Departamento;
use App\Models\Entrada;
use App\Models\Movimiento;
use App\Models\Producto;
use App\Models\Salida;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;

/**
 * Kardex (Paso 6): historial de movimientos por producto y por departamento.
 * Solo lectura: los movimientos se crean únicamente desde InventarioService.
 */
class KardexController extends Controller
{
    /**
     * Sin producto: listado de productos con su stock y último movimiento.
     * Con ?producto_id=: kardex del producto en orden de registro, con saldo después de cada movimiento.
     */
    public function productos(Request $request)
    {
        $filtros = $this->validarFiltros($request, [
            'producto_id' => ['nullable', 'integer', 'exists:productos,id'],
            'tipo' => ['nullable', 'in:'.implode(',', array_keys(Movimiento::TIPOS))],
            'categoria_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'solicitud' => ['nullable', 'string', 'max:20'],
        ]);

        $selectorProductos = Producto::with('categoria')->orderBy('nombre')->get();

        if (empty($filtros['producto_id'])) {
            $productos = Producto::query()
                ->with('categoria')
                ->withCount(['movimientos' => fn ($q) => $this->filtrarFechas($q, $filtros)])
                ->withMax('movimientos as ultimo_movimiento', 'fecha')
                ->when($filtros['q'] ?? null, fn ($q, $b) => $q->where(fn ($w) => $w
                    ->where('nombre', 'like', "%{$b}%")->orWhere('codigo', 'like', "%{$b}%")))
                ->when($filtros['categoria_id'] ?? null, fn ($q, $id) => $q->where('categoria_id', $id))
                ->orderBy('nombre');

            if ($this->pideExcel($request)) {
                return KardexExport::productos($productos->get(), $filtros);
            }

            $productos = $productos->paginate(25)->withQueryString();

            return view('kardex.productos', [
                'producto' => null,
                'productos' => $productos,
                'selectorProductos' => $selectorProductos,
                'categorias' => Categoria::orderBy('nombre')->get(),
            ]);
        }

        $producto = Producto::with('categoria')->findOrFail($filtros['producto_id']);

        $base = Movimiento::query()
            ->where('producto_id', $producto->id)
            ->tap(fn ($q) => $this->filtrarFechas($q, $filtros))
            ->tap(fn ($q) => $this->filtrarSolicitud($q, $filtros))
            ->when($filtros['tipo'] ?? null, fn ($q, $t) => $q->where('tipo', $t));

        // Totales del período filtrado (no solo de la página visible).
        // Una anulación NO es un ingreso ni un egreso nuevo: descuenta del movimiento que anula.
        //   anulación de una salida (cantidad > 0) → resta de egresos
        //   anulación de una entrada (cantidad < 0) → resta de ingresos
        // Así: ingresos − egresos = saldo final − saldo inicial, y los ingresos son solo lo que realmente ingresó.
        $totales = (clone $base)->selectRaw('
                COALESCE(SUM(CASE WHEN tipo = \'entrada\' THEN cantidad WHEN tipo = \'anulacion\' AND cantidad < 0 THEN cantidad ELSE 0 END), 0) AS ingresos,
                COALESCE(SUM(CASE WHEN tipo = \'salida\' THEN -cantidad WHEN tipo = \'anulacion\' AND cantidad > 0 THEN -cantidad ELSE 0 END), 0) AS egresos,
                COALESCE(SUM(CASE WHEN tipo = \'anulacion\' AND cantidad < 0 THEN -cantidad ELSE 0 END), 0) AS ingresos_anulados,
                COALESCE(SUM(CASE WHEN tipo = \'anulacion\' AND cantidad > 0 THEN cantidad ELSE 0 END), 0) AS egresos_anulados,
                COUNT(*) AS movimientos,
                MIN(id) AS primero,
                MAX(id) AS ultimo')
            ->toBase()->first();

        $saldoInicial = $totales->primero ? Movimiento::whereKey($totales->primero)->value('stock_anterior') : null;
        $saldoFinal = $totales->ultimo ? Movimiento::whereKey($totales->ultimo)->value('stock_posterior') : null;

        $movimientos = (clone $base)
            ->with([
                'documento' => fn (MorphTo $m) => $m->morphWith([Entrada::class => ['proveedor'], Salida::class => ['solicitud']]),
                'departamento',
                'usuario',
            ])
            ->orderBy('id');

        if ($this->pideExcel($request)) {
            return KardexExport::producto($producto, $movimientos->get(), $totales, $saldoInicial, $saldoFinal, $filtros);
        }

        $movimientos = $movimientos->paginate(50)->withQueryString();

        return view('kardex.productos', compact('producto', 'movimientos', 'totales', 'saldoInicial', 'saldoFinal', 'selectorProductos'));
    }

    /**
     * Sin departamento: resumen de lo entregado a cada departamento.
     * Con ?departamento_id=: totales por producto y detalle de entregas y anulaciones.
     */
    public function departamentos(Request $request)
    {
        $filtros = $this->validarFiltros($request, [
            'departamento_id' => ['nullable', 'integer', 'exists:departamentos,id'],
            'producto_id' => ['nullable', 'integer', 'exists:productos,id'],
            'solicitud' => ['nullable', 'string', 'max:20'],
        ]);

        $selectorDepartamentos = Departamento::orderBy('nombre')->get();

        // Neto entregado = salidas menos devoluciones por anulación (en movimientos, las salidas son negativas)
        $agregados = 'COALESCE(SUM(CASE WHEN tipo = \'salida\' THEN -cantidad ELSE 0 END), 0) AS entregado,
                      COALESCE(SUM(CASE WHEN tipo = \'anulacion\' THEN cantidad ELSE 0 END), 0) AS anulado,
                      COALESCE(-SUM(cantidad), 0) AS neto';

        $base = Movimiento::query()
            ->whereNotNull('departamento_id')
            ->tap(fn ($q) => $this->filtrarFechas($q, $filtros))
            ->tap(fn ($q) => $this->filtrarSolicitud($q, $filtros))
            ->when($filtros['producto_id'] ?? null, fn ($q, $id) => $q->where('producto_id', $id));

        if (empty($filtros['departamento_id'])) {
            $resumen = (clone $base)
                ->select('departamento_id')
                ->selectRaw($agregados)
                // Actas vigentes: no cuenta las anuladas
                ->selectRaw('COUNT(DISTINCT CASE WHEN tipo = \'salida\' AND NOT EXISTS (SELECT 1 FROM salidas s WHERE s.id = movimientos.documento_id AND s.estado = \'anulada\') THEN documento_id END) AS actas')
                ->selectRaw('MAX(CASE WHEN tipo = \'salida\' THEN fecha END) AS ultima_entrega')
                ->groupBy('departamento_id')
                ->get()
                ->keyBy('departamento_id');

            // Todos los departamentos con historial o activos; los con más consumo primero
            $filas = $selectorDepartamentos
                ->filter(fn ($d) => $d->activo || $resumen->has($d->id))
                ->map(fn ($d) => (object) [
                    'departamento' => $d,
                    'entregado' => (int) ($resumen[$d->id]->entregado ?? 0),
                    'anulado' => (int) ($resumen[$d->id]->anulado ?? 0),
                    'neto' => (int) ($resumen[$d->id]->neto ?? 0),
                    'actas' => (int) ($resumen[$d->id]->actas ?? 0),
                    'ultima_entrega' => $resumen[$d->id]->ultima_entrega ?? null,
                ])
                ->sortBy([['neto', 'desc'], [fn ($a, $b) => strcmp($a->departamento->nombre, $b->departamento->nombre)]])
                ->values();

            if ($this->pideExcel($request)) {
                return KardexExport::departamentos($filas, $filtros, isset($filtros['producto_id']) ? Producto::find($filtros['producto_id']) : null);
            }

            return view('kardex.departamentos', [
                'departamento' => null,
                'filas' => $filas,
                'selectorDepartamentos' => $selectorDepartamentos,
                'selectorProductos' => Producto::with('categoria')->orderBy('nombre')->get(),
            ]);
        }

        $departamento = Departamento::findOrFail($filtros['departamento_id']);
        $base->where('departamento_id', $departamento->id);

        $porProducto = (clone $base)
            ->select('producto_id')
            ->selectRaw($agregados)
            ->groupBy('producto_id')
            ->get()
            ->load('producto.categoria')
            ->sortByDesc('neto')
            ->values();

        $movimientos = (clone $base)
            ->with(['documento' => fn (MorphTo $m) => $m->morphWith([Salida::class => ['solicitud']]), 'producto', 'usuario'])
            ->orderByDesc('fecha')->orderByDesc('id');

        if ($this->pideExcel($request)) {
            return KardexExport::departamento($departamento, $porProducto, $movimientos->get(), $filtros,
                isset($filtros['producto_id']) ? Producto::find($filtros['producto_id']) : null);
        }

        $movimientos = $movimientos->paginate(50)->withQueryString();

        return view('kardex.departamentos', [
            'departamento' => $departamento,
            'porProducto' => $porProducto,
            'movimientos' => $movimientos,
            'selectorDepartamentos' => $selectorDepartamentos,
            'selectorProductos' => Producto::with('categoria')->orderBy('nombre')->get(),
        ]);
    }

    private function validarFiltros(Request $request, array $reglas): array
    {
        return $request->validate($reglas + [
            'desde' => ['nullable', 'date'],
            'hasta' => array_filter(['nullable', 'date', $request->filled('desde') ? 'after_or_equal:desde' : null]),
        ], [], ['desde' => 'fecha desde', 'hasta' => 'fecha hasta']);
    }

    /** Movimientos de las actas de entrega que despacharon una solicitud (por folio SO, completo o en parte). */
    private function filtrarSolicitud($query, array $filtros)
    {
        return $query->when($filtros['solicitud'] ?? null, fn ($q, $folio) => $q->whereHasMorph('documento', [Salida::class],
            fn ($s) => $s->whereHas('solicitud', fn ($so) => $so->where('folio', 'like', '%'.trim($folio).'%'))));
    }

    /** @param  \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Eloquent\Relations\Relation  $query */
    private function filtrarFechas($query, array $filtros)
    {
        return $query
            ->when($filtros['desde'] ?? null, fn ($q, $d) => $q->whereDate('fecha', '>=', $d))
            ->when($filtros['hasta'] ?? null, fn ($q, $h) => $q->whereDate('fecha', '<=', $h));
    }
}
