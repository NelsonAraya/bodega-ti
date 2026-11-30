<?php

namespace App\Http\Controllers;

use App\Exports\ReportesExport;
use App\Models\Categoria;
use App\Models\Movimiento;
use App\Models\Producto;
use Illuminate\Http\Request;

/**
 * Alertas de stock mínimo (Paso 7): listado de reposición.
 */
class AlertaStockController extends Controller
{
    /** Días usados para calcular el consumo reciente que orienta la compra. */
    public const DIAS_CONSUMO = 90;

    public function __invoke(Request $request)
    {
        $productos = Producto::enAlerta()
            ->with('categoria')
            ->when($request->categoria_id, fn ($q, $id) => $q->where('categoria_id', $id))
            ->when($request->boolean('agotados'), fn ($q) => $q->where('stock_actual', '<=', 0))
            ->orderBy('stock_actual')
            ->orderByRaw('stock_minimo - stock_actual DESC')
            ->orderBy('nombre')
            ->get();

        $ids = $productos->pluck('id');

        // Consumo neto de los últimos 90 días (salidas menos sus anulaciones)
        $consumo = Movimiento::whereIn('producto_id', $ids)
            ->whereNotNull('departamento_id')
            ->where('fecha', '>=', now()->subDays(self::DIAS_CONSUMO)->startOfDay())
            ->groupBy('producto_id')
            ->selectRaw('producto_id, -SUM(cantidad) AS total')
            ->pluck('total', 'producto_id');

        $ultimoIngreso = Movimiento::whereIn('producto_id', $ids)
            ->where('tipo', 'entrada')
            ->groupBy('producto_id')
            ->selectRaw('producto_id, MAX(fecha) AS fecha')
            ->pluck('fecha', 'producto_id');

        if ($this->pideExcel($request)) {
            $info = ['Fecha: '.now()->format('d-m-Y')];
            if ($categoria = Categoria::find($request->categoria_id)) {
                $info[] = "Categoría: {$categoria->nombre}";
            }
            if ($request->boolean('agotados')) {
                $info[] = 'Solo productos agotados';
            }

            return ReportesExport::reposicion($productos, $consumo, $ultimoIngreso, self::DIAS_CONSUMO, $info);
        }

        return view('alertas.index', [
            'productos' => $productos,
            'consumo' => $consumo,
            'ultimoIngreso' => $ultimoIngreso,
            'categorias' => Categoria::orderBy('nombre')->get(),
            'dias' => self::DIAS_CONSUMO,
        ]);
    }
}
