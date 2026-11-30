<?php

namespace App\Http\Controllers;

use App\Models\Categoria;
use App\Models\Departamento;
use App\Models\Solicitud;
use App\Rules\RutValido;
use App\Services\SolicitudService;
use App\Support\Rut;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Solicitudes de insumos (acta de pedido SO-AAAA-NNNN).
 * - Solicitante: crea para sus centros de costo autorizados, ve y cancela las suyas.
 * - Bodega (admin, bodeguero): ve todas, registra a nombre de alguien, aprueba o rechaza.
 * - Consulta: ve todas.
 */
class SolicitudController extends Controller
{
    public function index(Request $request)
    {
        $usuario = $request->user();

        $solicitudes = Solicitud::query()
            ->visiblesPara($usuario)
            ->with(['departamento', 'usuario'])
            ->withCount('detalles')
            ->withSum('detalles as total_solicitado', 'cantidad_solicitada')
            ->when($request->q, fn ($q, $buscar) => $q->where(fn ($w) => $w
                ->where('folio', 'like', "%{$buscar}%")
                ->orWhere('solicitante_nombre', 'like', "%{$buscar}%")))
            ->when($request->departamento_id, fn ($q, $id) => $q->where('departamento_id', $id))
            ->when($request->estado, fn ($q, $e) => $e === 'por_entregar' ? $q->aprobadasPorEntregar() : $q->where('estado', $e))
            ->when($request->desde, fn ($q, $d) => $q->whereDate('fecha', '>=', $d))
            ->when($request->hasta, fn ($q, $h) => $q->whereDate('fecha', '<=', $h))
            // Las pendientes primero (las más antiguas arriba, para atenderlas en orden); luego el resto, recientes primero
            ->orderByRaw("CASE WHEN estado = 'pendiente' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN estado = 'pendiente' THEN fecha END ASC")
            ->latest('fecha')->latest('id')
            ->paginate(15)
            ->withQueryString();

        $departamentos = $usuario->esSolicitante()
            ? $usuario->centrosAutorizados
            : Departamento::orderBy('nombre')->get();

        return view('solicitudes.index', compact('solicitudes', 'departamentos'));
    }

    public function create(Request $request)
    {
        $usuario = $request->user();

        return view('solicitudes.create', [
            'esBodega' => ! $usuario->esSolicitante(),
            'departamentos' => $this->centrosPermitidos($request)->get(),
            'categorias' => Categoria::with(['productos' => fn ($q) => $q->activos()->orderBy('nombre')])
                ->orderBy('nombre')->get()->filter(fn ($c) => $c->productos->isNotEmpty()),
        ]);
    }

    public function store(Request $request, SolicitudService $servicio)
    {
        $usuario = $request->user();
        $esBodega = ! $usuario->esSolicitante();
        $request->merge(['solicitante_rut' => Rut::limpiar($request->solicitante_rut)]);

        $datos = $request->validate([
            'departamento_id' => ['required', Rule::in($this->centrosPermitidos($request)->pluck('departamentos.id')->all())],
            'solicitante_nombre' => [Rule::requiredIf($esBodega), 'nullable', 'string', 'max:150'],
            'solicitante_rut' => ['nullable', new RutValido],
            'solicitante_cargo' => ['nullable', 'string', 'max:120'],
            'medio' => [Rule::requiredIf($esBodega), 'nullable', Rule::in(array_keys(array_diff_key(Solicitud::MEDIOS, ['sistema' => 1])))],
            'comentario' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.producto_id' => ['required', 'distinct', Rule::exists('productos', 'id')->where('activo', true)],
            'items.*.cantidad' => ['required', 'integer', 'min:1', 'max:100000'],
        ], [
            'departamento_id.required' => 'Seleccione el centro de costo.',
            'departamento_id.in' => 'No está autorizado para pedir para ese centro de costo.',
            'items.required' => 'Debe agregar al menos un producto.',
            'items.max' => 'Máximo 100 productos por documento.',
            'items.*.producto_id.required' => 'Seleccione el producto.',
            'items.*.producto_id.distinct' => 'El producto está repetido en el detalle.',
            'items.*.cantidad.min' => 'La cantidad debe ser mayor a 0.',
        ], [
            'departamento_id' => 'centro de costo',
            'solicitante_nombre' => 'nombre de quien solicita',
            'solicitante_rut' => 'RUT',
            'medio' => 'medio de la solicitud',
        ]);

        // El solicitante pide a su nombre; la bodega registra a nombre de quien pidió por otro medio
        $solicitante = $esBodega
            ? ['solicitante_nombre' => $datos['solicitante_nombre'], 'solicitante_rut' => $datos['solicitante_rut'] ?? null,
                'solicitante_cargo' => $datos['solicitante_cargo'] ?? null, 'medio' => $datos['medio']]
            : ['solicitante_nombre' => $usuario->name, 'solicitante_rut' => $usuario->rut,
                'solicitante_cargo' => $usuario->cargo, 'medio' => 'sistema'];

        $solicitud = $servicio->registrar($solicitante + [
            'departamento_id' => $datos['departamento_id'],
            'comentario' => $datos['comentario'] ?? null,
        ], collect($datos['items'])->map(fn ($i) => [
            'producto_id' => (int) $i['producto_id'],
            'cantidad' => (int) $i['cantidad'],
        ])->all(), $usuario);

        return redirect()->route('solicitudes.show', $solicitud)
            ->with('success', "Solicitud {$solicitud->folio} enviada. La bodega la revisará y verá aquí su estado.");
    }

    public function show(Request $request, Solicitud $solicitud)
    {
        Gate::authorize('ver-solicitud', $solicitud);
        $solicitud->load(['detalles.producto.categoria', 'departamento', 'usuario', 'revisadaPor', 'saldoCerradoPor',
            'salidas' => fn ($q) => $q->withSum('detalles as total_unidades', 'cantidad')]);

        return view('solicitudes.show', compact('solicitud'));
    }

    /** Acta de pedido en PDF (?descargar=1 para descargar). */
    public function acta(Request $request, Solicitud $solicitud)
    {
        Gate::authorize('ver-solicitud', $solicitud);
        $solicitud->load(['detalles.producto', 'departamento', 'usuario', 'revisadaPor', 'saldoCerradoPor', 'salidas']);

        $pdf = Pdf::loadView('pdf.acta-pedido', ['solicitud' => $solicitud])->setPaper('letter');
        $archivo = "Solicitud-{$solicitud->folio}.pdf";

        return $request->boolean('descargar') ? $pdf->download($archivo) : $pdf->stream($archivo);
    }

    public function aprobar(Request $request, Solicitud $solicitud, SolicitudService $servicio)
    {
        $datos = $request->validate([
            'aprobadas' => ['required', 'array', 'max:100'],
            'aprobadas.*' => ['required', 'integer', 'min:0'],
            'observacion' => ['nullable', 'string', 'max:1000'],
        ], [
            'aprobadas.*.required' => 'Indique la cantidad aprobada (0 si no se aprueba).',
            'aprobadas.*.min' => 'La cantidad no puede ser negativa.',
        ]);

        try {
            $servicio->aprobar($solicitud, $datos['aprobadas'], $datos['observacion'] ?? null, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $solicitud->load('detalles');
        $parcial = $solicitud->detalles->contains(fn ($d) => $d->cantidad_aprobada < $d->cantidad_solicitada);

        return redirect()->route('solicitudes.show', $solicitud)
            ->with('success', "Solicitud {$solicitud->folio} aprobada".($parcial ? ' parcialmente (con cantidades menores a lo pedido).' : '.'));
    }

    public function rechazar(Request $request, Solicitud $solicitud, SolicitudService $servicio)
    {
        $datos = $request->validate(
            ['motivo_rechazo' => ['required', 'string', 'min:5', 'max:1000']],
            ['motivo_rechazo.required' => 'Indique el motivo del rechazo; el solicitante lo verá.'],
            ['motivo_rechazo' => 'motivo del rechazo'],
        );

        try {
            $servicio->rechazar($solicitud, $datos['motivo_rechazo'], $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('solicitudes.show', $solicitud)->with('success', "Solicitud {$solicitud->folio} rechazada.");
    }

    /** Lo que falta por entregar ya no se entregará. */
    public function cerrarSaldo(Request $request, Solicitud $solicitud, SolicitudService $servicio)
    {
        $datos = $request->validate(
            ['motivo_cierre' => ['required', 'string', 'min:5', 'max:255']],
            ['motivo_cierre.required' => 'Indique por qué no se entregará el saldo; el solicitante lo verá.'],
            ['motivo_cierre' => 'motivo'],
        );

        try {
            $servicio->cerrarSaldo($solicitud, $datos['motivo_cierre'], $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('solicitudes.show', $solicitud)
            ->with('success', "Solicitud {$solicitud->folio} cerrada: el saldo pendiente ya no se entregará.");
    }

    public function cancelar(Request $request, Solicitud $solicitud, SolicitudService $servicio)
    {
        Gate::authorize('cancelar-solicitud', $solicitud);

        try {
            $servicio->cancelar($solicitud);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('solicitudes.show', $solicitud)->with('success', "Solicitud {$solicitud->folio} cancelada.");
    }

    /** Centros de costo activos para los que el usuario puede pedir: el solicitante solo los autorizados. */
    private function centrosPermitidos(Request $request)
    {
        $usuario = $request->user();

        return $usuario->esSolicitante()
            ? $usuario->centrosAutorizados()->where('departamentos.activo', true)
            : Departamento::activos()->orderBy('nombre');
    }
}
