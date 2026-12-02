<?php

namespace App\Http\Controllers;

use App\Models\Producto;
use App\Services\ReporteConsumo;

class DashboardController extends Controller
{
    public function __invoke(ReporteConsumo $reporte)
    {
        // El solicitante no ve el Inicio de la bodega: su página de entrada son sus solicitudes
        if (auth()->user()->esSolicitante()) {
            return redirect()->route('solicitudes.index');
        }

        $hoy = now();
        // Los indicadores de consumo consideran solo insumos (los equipos no se mezclan con papel, tinta y tóner)
        $insumos = ['tipo' => 'insumo'];
        $mesActual = $insumos + ['desde' => $hoy->copy()->startOfMonth()->toDateString(), 'hasta' => $hoy->toDateString()];
        $mesAnterior = $insumos + [
            'desde' => $hoy->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            'hasta' => $hoy->copy()->subMonthNoOverflow()->endOfMonth()->toDateString(),
        ];
        $desde12 = $hoy->copy()->subMonthsNoOverflow(11)->startOfMonth();
        $ultimos12 = $insumos + ['desde' => $desde12->toDateString(), 'hasta' => $hoy->toDateString()];
        $desde6 = $hoy->copy()->subMonthsNoOverflow(5)->startOfMonth();

        return view('dashboard', [
            'mes' => $reporte->totales($mesActual),
            'mesAnterior' => $reporte->totales($mesAnterior),
            'meses' => $reporte->porMes($insumos + ['desde' => $desde6->toDateString(), 'hasta' => $hoy->toDateString()], $desde6, $hoy),
            'topDepartamentos' => $reporte->porDepartamento($ultimos12, 'unidades', 5),
            'bajoStock' => Producto::enAlerta()->with('categoria')
                ->orderBy('stock_actual')->orderByRaw('stock_minimo - stock_actual DESC')->limit(10)->get(),
            'totalAlertas' => Producto::enAlerta()->count(),
            'totalAgotados' => Producto::enAlerta()->where('stock_actual', '<=', 0)->count(),
        ]);
    }
}
