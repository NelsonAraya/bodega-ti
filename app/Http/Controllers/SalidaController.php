<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\GestionaActas;
use App\Exports\ActasExport;
use App\Models\Categoria;
use App\Models\Departamento;
use App\Models\Producto;
use App\Models\Receptor;
use App\Models\Salida;
use App\Models\Solicitud;
use App\Rules\RutValido;
use App\Services\CorreoActa;
use App\Services\InventarioService;
use App\Services\StockInsuficienteException;
use App\Support\Rut;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

class SalidaController extends Controller
{
    use GestionaActas;

    public function index(Request $request)
    {
        $salidas = Salida::query()
            ->with(['departamento', 'usuario'])
            ->withCount('detalles')
            ->withSum('detalles as total_unidades', 'cantidad')
            ->when($request->q, fn ($q, $buscar) => $q->where(fn ($w) => $w
                ->where('folio', 'like', "%{$buscar}%")
                ->orWhere('recibido_por_nombre', 'like', "%{$buscar}%")
                ->orWhere('numero_solicitud', 'like', "%{$buscar}%")))
            ->when($request->departamento_id, fn ($q, $id) => $q->where('departamento_id', $id))
            ->when($request->desde, fn ($q, $d) => $q->whereDate('fecha', '>=', $d))
            ->when($request->hasta, fn ($q, $h) => $q->whereDate('fecha', '<=', $h))
            ->when($request->estado, fn ($q, $e) => $q->where('estado', $e))
            ->latest('fecha')->latest('id');

        if ($this->pideExcel($request)) {
            return ActasExport::salidas($salidas->with('detalles.producto')->get(), $this->infoFiltros($request));
        }

        $salidas = $salidas->paginate(15)->withQueryString();

        $departamentos = Departamento::orderBy('nombre')->get();

        return view('salidas.index', compact('salidas', 'departamentos'));
    }

    /**
     * Nueva salida. Con ?solicitud=ID despacha esa solicitud aprobada: el centro de costo queda fijo,
     * solo se ofrecen sus productos con saldo y stock, y se propone como receptor a quien la pidió.
     */
    public function create(Request $request)
    {
        $solicitud = null;
        if ($request->filled('solicitud')) {
            $solicitud = Solicitud::with(['detalles.producto', 'departamento'])->findOrFail($request->solicitud);
            if (! $solicitud->porEntregar()) {
                return redirect()->route('solicitudes.show', $solicitud)
                    ->with('error', "La solicitud {$solicitud->folio} no tiene nada por entregar (estado: {$solicitud->estado_texto}).");
            }
        }

        $saldos = $solicitud?->detalles->filter(fn ($d) => $d->saldo > 0)->pluck('saldo', 'producto_id');

        $categorias = Categoria::with(['productos' => fn ($q) => $q->activos()->where('stock_actual', '>', 0)
            ->when($saldos, fn ($q) => $q->whereIn('id', $saldos->keys()))->orderBy('nombre')])
            ->orderBy('nombre')->get()->filter(fn ($c) => $c->productos->isNotEmpty());

        return view('salidas.create', [
            'solicitud' => $solicitud,
            'saldos' => $saldos,
            'departamentos' => Departamento::activos()->orderBy('nombre')->get(),
            // Todas las personas activas: alguien puede recibir para distintos centros de costo
            'receptores' => Receptor::activos()->with('departamento')->orderBy('nombre')->get(),
            'categorias' => $categorias,
            // Para avisar, en una salida directa, que el centro de costo tiene solicitudes aprobadas por entregar
            'porEntregar' => $solicitud ? collect() : Solicitud::aprobadasPorEntregar()->orderBy('fecha')->get(['id', 'folio', 'departamento_id'])
                ->groupBy('departamento_id')
                ->map(fn ($g) => $g->map(fn ($s) => ['folio' => $s->folio, 'url' => route('salidas.create', ['solicitud' => $s->id])])->values()),
        ]);
    }

    public function store(Request $request, InventarioService $inventario)
    {
        $nuevo = $request->boolean('nuevo_receptor');
        $request->merge(['nuevo_rut' => Rut::limpiar($request->nuevo_rut)]);

        $validador = validator($request->all(), [
            'solicitud_id' => ['nullable', 'integer', Rule::exists('solicitudes', 'id')],
            'departamento_id' => ['required', Rule::exists('departamentos', 'id')->where('activo', true)],
            // Cualquier persona activa, sea cual sea el centro de costo con que se registró
            'receptor_id' => [Rule::requiredIf(! $nuevo), 'nullable',
                Rule::exists('receptores', 'id')->where('activo', true)],
            'nuevo_nombre' => [Rule::requiredIf($nuevo), 'nullable', 'string', 'max:150'],
            'nuevo_rut' => ['nullable', new RutValido, function ($atributo, $rut, $falla) use ($nuevo) {
                $existente = $nuevo && $rut ? Receptor::with('departamento')->where('rut', $rut)->first() : null;
                if ($existente) {
                    $falla($existente->activo
                        ? "Este RUT ya está registrado: {$existente->nombre}"
                            .($existente->departamento ? " ({$existente->departamento->nombre})" : '')
                            .'. Desmarque «persona nueva» y búsquela en la lista (puede recibir para cualquier centro de costo).'
                        : "Este RUT ya está registrado a nombre de {$existente->nombre}, pero está desactivado. Actívelo en Mantenedores › Receptores.");
                }
            }],
            'nuevo_cargo' => ['nullable', 'string', 'max:120'],
            'numero_solicitud' => ['nullable', 'string', 'max:50'],
            'motivo' => ['nullable', 'string', 'max:255'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.producto_id' => ['required', 'distinct', Rule::exists('productos', 'id')->where('activo', true)],
            'items.*.cantidad' => ['required', 'integer', 'min:1', 'max:1000000'],
        ], [
            'items.required' => 'Debe agregar al menos un producto.',
            'items.max' => 'Máximo 100 productos por documento.',
            'items.*.producto_id.required' => 'Seleccione el producto.',
            'items.*.producto_id.distinct' => 'El producto está repetido en el detalle.',
            'items.*.cantidad.min' => 'La cantidad debe ser mayor a 0.',
            'receptor_id.required' => 'Seleccione quién recibe.',
            'receptor_id.exists' => 'La persona seleccionada no existe o está desactivada.',
        ], [
            'departamento_id' => 'centro de costo',
            'nuevo_nombre' => 'nombre de quien recibe',
            'nuevo_rut' => 'RUT',
        ]);

        // Verifica stock disponible por cada producto para mostrar el error en la fila
        $validador->after(function (Validator $v) use ($request) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $stocks = Producto::whereIn('id', collect($request->items)->pluck('producto_id'))->pluck('stock_actual', 'id');
            foreach ($request->items as $i => $item) {
                $disponible = $stocks[$item['producto_id']] ?? 0;
                if ((int) $item['cantidad'] > $disponible) {
                    $v->errors()->add("items.{$i}.cantidad", "Stock insuficiente: disponible {$disponible}.");
                }
            }
        });

        $datos = $validador->validate();

        $items = collect($datos['items'])->map(fn ($i) => [
            'producto_id' => (int) $i['producto_id'],
            'cantidad' => (int) $i['cantidad'],
        ])->all();

        $solicitud = empty($datos['solicitud_id']) ? null : Solicitud::find($datos['solicitud_id']);

        try {
            $salida = DB::transaction(function () use ($datos, $items, $nuevo, $request, $inventario, $solicitud) {
                $receptor = $nuevo
                    ? Receptor::create([
                        'nombre' => $datos['nuevo_nombre'],
                        'rut' => $datos['nuevo_rut'] ?? null,
                        'cargo' => $datos['nuevo_cargo'] ?? null,
                        'departamento_id' => $datos['departamento_id'],
                    ])
                    : Receptor::findOrFail($datos['receptor_id']);

                return $inventario->registrarSalida([
                    'fecha' => now(), // automática: la pone el sistema al guardar
                    'departamento_id' => $datos['departamento_id'],
                    'solicitud_id' => $solicitud?->id,
                    'receptor_id' => $receptor->id,
                    'recibido_por_nombre' => $receptor->nombre,
                    'recibido_por_rut' => $receptor->rut,
                    'recibido_por_cargo' => $receptor->cargo,
                    'numero_solicitud' => $solicitud?->folio ?? ($datos['numero_solicitud'] ?? null),
                    'motivo' => $datos['motivo'] ?? null,
                    'observaciones' => $datos['observaciones'] ?? null,
                ], $items, $request->user());
            });
        } catch (StockInsuficienteException|InvalidArgumentException $e) {
            // Otro usuario retiró stock o despachó la solicitud mientras se llenaba el formulario
            return back()->withInput()->with('error', $e->getMessage());
        }

        // Código QR para que quien recibe firme desde su celular (si tiene RUT)
        // (refresh: el estado "pendiente_firma" lo pone la base por defecto)
        $salida->refresh()->renovarQr();

        // Firma de quien entrega en bodega (copia de la firma de su Perfil)
        $salida->estamparFirmaBodega($request->user());

        // Aviso si la entrega dejó productos en o bajo su stock mínimo
        $enAlerta = Producto::enAlerta()->whereIn('id', array_column($items, 'producto_id'))->orderBy('nombre')->get();
        $aviso = $enAlerta->isEmpty() ? null : 'Atención, stock bajo el mínimo: '.$enAlerta
            ->map(fn ($p) => "{$p->nombre} quedó con {$p->stock_actual} (mínimo {$p->stock_minimo})")
            ->join('; ').'. Revise Alertas para reponer.';

        $mensaje = "Salida registrada. Acta de entrega {$salida->folio} generada y stock descontado.";
        if ($solicitud) {
            $solicitud->refresh();
            $mensaje .= " Solicitud {$solicitud->folio}: ".mb_strtolower($solicitud->estado_texto)
                .($solicitud->estado === 'parcial' ? " (quedan {$solicitud->load('detalles')->total_saldo} unidades por entregar)." : '.');
        }

        return redirect()->route('salidas.show', $salida)
            ->with('success', $mensaje)
            ->with('warning', $aviso);
    }

    public function show(Salida $salida)
    {
        $salida->load(['detalles.producto.categoria', 'departamento', 'usuario', 'anuladaPor', 'solicitud', 'receptor', 'correos.usuario']);

        return view('salidas.show', compact('salida'));
    }

    /** Acta de entrega en PDF (?descargar=1 para descargar en vez de ver). */
    public function acta(Request $request, Salida $salida)
    {
        $pdf = $salida->pdfActa();
        $archivo = "Acta-Entrega-{$salida->folio}.pdf";

        return $request->boolean('descargar') ? $pdf->download($archivo) : $pdf->stream($archivo);
    }

    /** Sube el escaneo del acta firmada (estado → Firmada). */
    public function subirFirmada(Request $request, Salida $salida)
    {
        return $this->guardarActaFirmada($request, $salida, 'salidas');
    }

    public function verFirmada(Request $request, Salida $salida)
    {
        return $this->mostrarActaFirmada($request, $salida);
    }

    /** Genera un código QR nuevo para firmar desde el celular (el anterior deja de servir). */
    public function renovarQr(Salida $salida)
    {
        if (! $salida->admiteFirmaQr()) {
            return back()->with('error', "El acta {$salida->folio} no se puede firmar con código QR.");
        }

        $salida->renovarQr();

        return back()->with('success', "Código QR nuevo para el acta {$salida->folio}. Vence el "
            .$salida->firma_qr_expira_at->format('d-m-Y \a \l\a\s H:i').'. El código anterior ya no sirve.');
    }

    /** Envía el acta firmada por correo desde la pantalla del acta (bodega). */
    public function enviarCorreo(Request $request, Salida $salida, CorreoActa $correo)
    {
        $datos = $request->validateWithBag('correo', [
            'email' => ['required', 'email:rfc', 'max:150'],
        ], [
            'email.required' => 'Escriba el correo al que se enviará el acta.',
            'email.email' => 'El correo no es válido.',
        ]);

        if (! $salida->admiteCorreo()) {
            return back()->with('error', "El acta {$salida->folio} aún no está firmada; solo se envían por correo actas firmadas.");
        }

        if (! $correo->enviar($salida, $datos['email'], 'bodega', $request->user(), $request->ip())) {
            return back()->with('error', 'No se pudo enviar el correo. Revise la configuración del servidor de correo o intente más tarde.');
        }

        return back()->with('success', "Acta {$salida->folio} enviada a {$datos['email']}.");
    }

    /** Estado del acta (la pantalla del acta lo consulta para enterarse cuando firman desde el celular). */
    public function estado(Salida $salida)
    {
        return response()->json(['estado' => $salida->estado]);
    }

    /** Anula el acta con motivo y revierte el stock. */
    public function anular(Request $request, Salida $salida, InventarioService $inventario)
    {
        return $this->anularActa($request, $salida, fn (string $motivo) => $inventario->anularSalida($salida, $motivo, $request->user()));
    }

    /** Filtros aplicados al listado, en texto para el encabezado del Excel. */
    private function infoFiltros(Request $request): array
    {
        $info = [\App\Support\ExcelExport::periodo($request->desde, $request->hasta)];
        if ($departamento = Departamento::find($request->departamento_id)) {
            $info[] = "Centro de costo: {$departamento->nombre}";
        }
        if ($request->q) {
            $info[] = "Búsqueda: {$request->q}";
        }
        if ($request->estado) {
            $info[] = 'Estado: '.(Salida::ESTADOS[$request->estado] ?? $request->estado);
        }

        return $info;
    }
}
