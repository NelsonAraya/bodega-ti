<?php

namespace App\Http\Controllers;

use App\Exports\InformeMensualExport;
use App\Exports\ReportesExport;
use App\Models\Categoria;
use App\Models\Departamento;
use App\Models\Producto;
use App\Models\Salida;
use App\Models\TipoCategoria;
use App\Services\InformeMensual;
use App\Services\ReporteConsumo;
use App\Support\ExcelExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Reportes de consumo y proyección de stock (Paso 8).
 */
class ReporteController extends Controller
{
    public const PERIODOS = [
        'ultimos_12' => 'Últimos 12 meses',
        'mes_actual' => 'Este mes',
        'mes_anterior' => 'Mes anterior',
        'anio_actual' => 'Este año',
        'anio_anterior' => 'Año anterior',
        'personalizado' => 'Personalizado',
    ];

    public const DIAS_PROYECCION = 90;

    public const ESTADOS_PROYECCION = [
        'agotado' => 'Agotado',
        'critico' => 'Menos de 30 días',
        'atencion' => '30 a 60 días',
        'ok' => 'Más de 60 días',
        'sin_consumo' => 'Sin consumo reciente',
    ];

    public function consumo(Request $request, ReporteConsumo $reporte)
    {
        $datos = $request->validate([
            'periodo' => ['nullable', 'in:'.implode(',', array_keys(self::PERIODOS))],
            'desde' => ['nullable', 'required_if:periodo,personalizado', 'date'],
            'hasta' => array_filter(['nullable', 'required_if:periodo,personalizado', 'date', $request->filled('desde') ? 'after_or_equal:desde' : null]),
            'tipo' => ['nullable', $this->reglaTipo()],
            'categoria_id' => ['nullable', 'integer', 'exists:categorias,id'],
            'producto_id' => ['nullable', 'integer', 'exists:productos,id'],
            'departamento_id' => ['nullable', 'integer', 'exists:departamentos,id'],
            'metrica' => ['nullable', 'in:unidades,valor'],
        ], [], ['desde' => 'fecha desde', 'hasta' => 'fecha hasta']);

        $periodo = $datos['periodo'] ?? 'ultimos_12';
        [$desde, $hasta] = $this->rango($periodo, $datos['desde'] ?? null, $datos['hasta'] ?? null);
        $metrica = $datos['metrica'] ?? 'unidades';

        $tipo = $datos['tipo'] ?? 'insumo';

        $filtros = [
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
            'tipo' => $this->tipoFiltro($tipo, $datos),
            'categoria_id' => $datos['categoria_id'] ?? null,
            'producto_id' => $datos['producto_id'] ?? null,
            'departamento_id' => $datos['departamento_id'] ?? null,
        ];

        if ($this->pideExcel($request)) {
            $info = [ExcelExport::periodo($filtros['desde'], $filtros['hasta']).' ('.self::PERIODOS[$periodo].')'];
            foreach ([
                'Tipo' => TipoCategoria::textoFiltro($filtros['tipo']),
                'Categoría' => Categoria::find($filtros['categoria_id'])?->nombre,
                'Producto' => Producto::find($filtros['producto_id'])?->nombre,
                'Centro de costo' => Departamento::find($filtros['departamento_id'])?->nombre,
            ] as $etiqueta => $valor) {
                if ($valor) {
                    $info[] = "{$etiqueta}: {$valor}";
                }
            }

            return ReportesExport::consumo(
                $reporte->totales($filtros),
                $reporte->porDepartamento($filtros, $metrica),
                $reporte->porMes($filtros, $desde, $hasta),
                $reporte->porProducto($filtros, $metrica), // todos, no solo el top 15
                $info,
            );
        }

        return view('reportes.consumo', [
            'periodo' => $periodo,
            'tipo' => $tipo,
            'desde' => $desde,
            'hasta' => $hasta,
            'metrica' => $metrica,
            'totales' => $reporte->totales($filtros),
            'departamentos' => $reporte->porDepartamento($filtros, $metrica),
            'productos' => $reporte->porProducto($filtros, $metrica, 15),
            'meses' => $reporte->porMes($filtros, $desde, $hasta),
            'categorias' => Categoria::orderBy('nombre')->get(),
            'tiposCategoria' => $this->tiposCategoria(),
            'listaProductos' => Producto::orderBy('nombre')->get(['id', 'nombre']),
            'listaDepartamentos' => Departamento::orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    public function proyeccion(Request $request, ReporteConsumo $reporte)
    {
        $datos = $request->validate([
            'tipo' => ['nullable', $this->reglaTipo()],
            'categoria_id' => ['nullable', 'integer', 'exists:categorias,id'],
        ]);

        $tipo = $datos['tipo'] ?? 'insumo';
        $tipoFiltro = $this->tipoFiltro($tipo, $datos);
        $filas = $reporte->proyeccion(self::DIAS_PROYECCION, $datos['categoria_id'] ?? null, $tipoFiltro);

        if ($this->pideExcel($request)) {
            $categoria = Categoria::find($datos['categoria_id'] ?? null);

            return ReportesExport::proyeccion($filas, self::DIAS_PROYECCION,
                ['Fecha de cálculo: '.now()->format('d-m-Y')
                    .($tipoFiltro ? ' · Tipo: '.TipoCategoria::textoFiltro($tipoFiltro) : '')
                    .($categoria ? " · Categoría: {$categoria->nombre}" : '')],
                self::ESTADOS_PROYECCION);
        }

        return view('reportes.proyeccion', [
            'filas' => $filas,
            'dias' => self::DIAS_PROYECCION,
            'tipo' => $tipo,
            'categorias' => Categoria::orderBy('nombre')->get(),
            'tiposCategoria' => $this->tiposCategoria(),
        ]);
    }

    /**
     * Informe mensual para jefatura: consumo por departamento y qué insumos se entregó a cada uno.
     * ?mes=AAAA-MM (por defecto el mes actual) · ?formato=pdf | excel
     */
    public function mensual(Request $request, InformeMensual $informe)
    {
        $datos = $request->validate([
            'mes' => ['nullable', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')],
        ], ['mes.before_or_equal' => 'No se puede generar el informe de un mes futuro.'], ['mes' => 'mes']);

        $mes = isset($datos['mes']) ? Carbon::createFromFormat('Y-m-d', $datos['mes'].'-01') : now();
        $resultado = $informe->generar($mes);
        $nombre = 'Informe consumo '.$resultado->mes->format('Y-m');

        if ($request->query('formato') === 'pdf') {
            $pdf = Pdf::loadView('pdf.informe-mensual', ['informe' => $resultado, 'usuario' => $request->user()])
                ->setPaper('letter');
            $archivo = Str::slug($nombre).'.pdf';

            return $request->boolean('descargar') ? $pdf->download($archivo) : $pdf->stream($archivo);
        }

        if ($this->pideExcel($request)) {
            return InformeMensualExport::descargar($resultado);
        }

        return view('reportes.mensual', [
            'informe' => $resultado,
            'meses' => $this->mesesDisponibles(),
        ]);
    }

    /**
     * Tipo a filtrar ('insumo' | 'otros' | id de tipo | null = todos). Si se eligió una categoría, manda la categoría
     * (así elegir «Notebooks» no queda vacío por estar el tipo en «Insumos»).
     */
    private function tipoFiltro(string $tipo, array $datos): ?string
    {
        return $tipo === 'todos' || ! empty($datos['categoria_id']) ? null : $tipo;
    }

    /** Valida el filtro de tipo: 'insumo' | 'otros' | 'todos' | id de un tipo de categoría. */
    private function reglaTipo(): \Closure
    {
        return function (string $atributo, mixed $valor, \Closure $falla) {
            if (! TipoCategoria::filtroValido($valor)) {
                $falla('El tipo seleccionado no es válido.');
            }
        };
    }

    private function tiposCategoria()
    {
        return TipoCategoria::orderByDesc('cuenta_como_insumo')->orderBy('nombre')->get();
    }

    /** Meses desde la primera entrega registrada hasta el actual, el más reciente primero. */
    private function mesesDisponibles(): array
    {
        $primera = Salida::min('fecha');
        $desde = $primera ? Carbon::parse($primera)->startOfMonth() : now()->startOfMonth();
        $meses = [];
        for ($m = now()->startOfMonth(); $m->gte($desde); $m->subMonthNoOverflow()) {
            $meses[$m->format('Y-m')] = ucfirst($m->translatedFormat('F Y'));
        }

        return $meses;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function rango(string $periodo, ?string $desde, ?string $hasta): array
    {
        $hoy = now();

        return match ($periodo) {
            'mes_actual' => [$hoy->copy()->startOfMonth(), $hoy->copy()->endOfDay()],
            'mes_anterior' => [$hoy->copy()->subMonthNoOverflow()->startOfMonth(), $hoy->copy()->subMonthNoOverflow()->endOfMonth()],
            'anio_actual' => [$hoy->copy()->startOfYear(), $hoy->copy()->endOfDay()],
            'anio_anterior' => [$hoy->copy()->subYear()->startOfYear(), $hoy->copy()->subYear()->endOfYear()],
            'personalizado' => [Carbon::parse($desde)->startOfDay(), Carbon::parse($hasta)->endOfDay()],
            default => [$hoy->copy()->subMonthsNoOverflow(11)->startOfMonth(), $hoy->copy()->endOfDay()],
        };
    }
}
