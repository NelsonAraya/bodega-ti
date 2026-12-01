<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\GestionaActas;
use App\Exports\ActasExport;
use App\Models\Categoria;
use App\Models\Entrada;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Rules\RutValido;
use App\Services\InventarioService;
use App\Support\Rut;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EntradaController extends Controller
{
    use GestionaActas;

    public function index(Request $request)
    {
        $entradas = Entrada::query()
            ->with(['proveedor', 'usuario'])
            ->withCount('detalles')
            ->withSum('detalles as total_unidades', 'cantidad')
            ->when($request->q, fn ($q, $buscar) => $q->where(fn ($w) => $w
                ->where('folio', 'like', "%{$buscar}%")
                ->orWhere('numero_documento', 'like', "%{$buscar}%")
                ->orWhere('entregado_por_nombre', 'like', "%{$buscar}%")
                ->orWhereHas('proveedor', fn ($p) => $p->where('razon_social', 'like', "%{$buscar}%"))))
            ->when($request->desde, fn ($q, $d) => $q->whereDate('fecha', '>=', $d))
            ->when($request->hasta, fn ($q, $h) => $q->whereDate('fecha', '<=', $h))
            ->when($request->estado, fn ($q, $e) => $q->where('estado', $e))
            ->latest('fecha')->latest('id');

        if ($this->pideExcel($request)) {
            return ActasExport::entradas($entradas->with('detalles.producto')->get(), $this->infoFiltros($request));
        }

        $entradas = $entradas->paginate(15)->withQueryString();

        return view('entradas.index', compact('entradas'));
    }

    public function create()
    {
        return view('entradas.create', [
            'proveedores' => Proveedor::activos()->orderBy('razon_social')->get(),
            'categorias' => Categoria::with(['productos' => fn ($q) => $q->activos()->orderBy('nombre')])
                ->orderBy('nombre')->get()->filter(fn ($c) => $c->productos->isNotEmpty()),
        ]);
    }

    public function store(Request $request, InventarioService $inventario)
    {
        $request->merge(['entregado_por_rut' => Rut::limpiar($request->entregado_por_rut)]);

        $datos = $request->validate([
            'proveedor_id' => ['nullable', Rule::exists('proveedores', 'id')],
            'tipo_documento' => ['required', Rule::in(config('bodega.tipos_documento_entrada'))],
            'numero_documento' => ['nullable', 'string', 'max:50'],
            'entregado_por_nombre' => ['required', 'string', 'max:150'],
            'entregado_por_rut' => ['nullable', new RutValido],
            'entregado_por_cargo' => ['nullable', 'string', 'max:120'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.producto_id' => ['required', 'distinct', Rule::exists('productos', 'id')->where('activo', true)],
            'items.*.cantidad' => ['required', 'integer', 'min:1', 'max:1000000'],
            'items.*.precio_unitario' => ['nullable', 'numeric', 'min:0'],
        ], [
            'items.required' => 'Debe agregar al menos un producto.',
            'items.max' => 'Máximo 100 productos por documento.',
            'items.*.producto_id.required' => 'Seleccione el producto.',
            'items.*.producto_id.distinct' => 'El producto está repetido en el detalle.',
            'items.*.cantidad.min' => 'La cantidad debe ser mayor a 0.',
        ], [
            'tipo_documento' => 'tipo de documento',
            'entregado_por_nombre' => 'nombre de quien entrega',
        ]);

        $items = collect($datos['items'])->map(fn ($i) => [
            'producto_id' => (int) $i['producto_id'],
            'cantidad' => (int) $i['cantidad'],
            'precio_unitario' => ($i['precio_unitario'] ?? '') === '' ? null : $i['precio_unitario'],
        ])->all();

        unset($datos['items']);
        // La fecha y hora las pone el sistema al guardar (no se ingresan a mano): así nadie registra movimientos
        // en un mes ya informado y el informe mensual de ese mes no cambia.
        $datos['fecha'] = now();

        $entrada = $inventario->registrarEntrada($datos, $items, $request->user());
        // Firma de quien recibe en bodega (copia de la firma de su Perfil)
        $entrada->estamparFirmaBodega($request->user());

        // Aviso: solicitudes aprobadas que esperaban alguno de los productos que llegaron
        $esperando = \App\Models\Solicitud::esperando(array_column($items, 'producto_id'))->count();

        return redirect()->route('entradas.show', $entrada)
            ->with('success', "Entrada registrada. Acta de recepción {$entrada->folio} generada y stock actualizado.")
            ->with('warning', $esperando ? "Hay {$esperando} solicitud(es) aprobada(s) esperando productos que acaban de llegar. Véalas abajo para despacharlas." : null);
    }

    public function show(Entrada $entrada)
    {
        $entrada->load(['detalles.producto.categoria', 'proveedor', 'usuario', 'anuladaPor']);

        // Solicitudes aprobadas que esperan productos de esta entrada (para despacharlas desde aquí)
        $productoIds = $entrada->detalles->pluck('producto_id')->all();
        $esperando = $entrada->estaAnulada() || auth()->user()->cannot('operar') ? collect()
            : \App\Models\Solicitud::esperando($productoIds)->with(['departamento', 'detalles.producto'])->orderBy('fecha')->get();

        return view('entradas.show', compact('entrada', 'esperando', 'productoIds'));
    }

    /** Acta de recepción en PDF (?descargar=1 para descargar en vez de ver). */
    public function acta(Request $request, Entrada $entrada)
    {
        $entrada->load(['detalles.producto', 'proveedor', 'usuario', 'anuladaPor']);

        $pdf = Pdf::loadView('pdf.acta-recepcion', ['entrada' => $entrada])->setPaper('letter');
        $archivo = "Acta-Recepcion-{$entrada->folio}.pdf";

        return $request->boolean('descargar') ? $pdf->download($archivo) : $pdf->stream($archivo);
    }

    /** Sube el escaneo del acta firmada (estado → Firmada). */
    public function subirFirmada(Request $request, Entrada $entrada)
    {
        return $this->guardarActaFirmada($request, $entrada, 'entradas');
    }

    public function verFirmada(Request $request, Entrada $entrada)
    {
        return $this->mostrarActaFirmada($request, $entrada);
    }

    /** Anula el acta con motivo y revierte el stock. */
    public function anular(Request $request, Entrada $entrada, InventarioService $inventario)
    {
        return $this->anularActa($request, $entrada, fn (string $motivo) => $inventario->anularEntrada($entrada, $motivo, $request->user()));
    }

    /** Filtros aplicados al listado, en texto para el encabezado del Excel. */
    private function infoFiltros(Request $request): array
    {
        $info = [\App\Support\ExcelExport::periodo($request->desde, $request->hasta)];
        if ($request->q) {
            $info[] = "Búsqueda: {$request->q}";
        }
        if ($request->estado) {
            $info[] = 'Estado: '.(Entrada::ESTADOS[$request->estado] ?? $request->estado);
        }

        return $info;
    }
}
