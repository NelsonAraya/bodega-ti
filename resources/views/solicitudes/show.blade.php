@use('App\Support\Rut')
@php
    $revisar = $solicitud->estaPendiente() && auth()->user()->can('operar');
    $aprobada = $solicitud->fueAprobada();
    $revisada = $aprobada || $solicitud->estado === 'rechazada';
    $despachar = $solicitud->porEntregar() && auth()->user()->can('operar');
    $n = fn ($v) => number_format((int) $v, 0, ',', '.');
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                Solicitud <span class="font-mono">{{ $solicitud->folio }}</span>
                <x-estado-solicitud :estado="$solicitud->estado" class="ms-2 align-middle" />
            </h2>
            <div class="flex flex-wrap gap-2">
                @if ($despachar)
                    <a href="{{ route('salidas.create', ['solicitud' => $solicitud->id]) }}"><x-primary-button type="button">Despachar (acta de entrega)</x-primary-button></a>
                @endif
                <a href="{{ route('solicitudes.acta', $solicitud) }}" target="_blank"><x-secondary-button type="button">Ver / imprimir PDF</x-secondary-button></a>
                <a href="{{ route('solicitudes.acta', [$solicitud, 'descargar' => 1]) }}"><x-secondary-button type="button">Descargar PDF</x-secondary-button></a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-5xl space-y-6 sm:px-6 lg:px-8">
            <x-flash />

            <div class="grid gap-6 bg-white p-6 text-sm shadow-sm sm:grid-cols-2 sm:rounded-lg">
                <dl class="space-y-2">
                    <div><dt class="inline font-medium text-gray-500">Fecha:</dt> <dd class="inline">{{ $solicitud->fecha->format('d-m-Y H:i') }}</dd></div>
                    <div><dt class="inline font-medium text-gray-500">Centro de costo:</dt> <dd class="inline">{{ $solicitud->departamento->nombre }}</dd></div>
                    <div><dt class="inline font-medium text-gray-500">Departamento:</dt> <dd class="inline">{{ $solicitud->departamento->area?->nombre ?: '—' }}</dd></div>
                </dl>
                <dl class="space-y-2">
                    <div>
                        <dt class="inline font-medium text-gray-500">Solicita:</dt>
                        <dd class="inline">{{ $solicitud->solicitante_nombre }}
                            {{ $solicitud->solicitante_rut ? '· '.Rut::formatear($solicitud->solicitante_rut) : '' }}
                            {{ $solicitud->solicitante_cargo ? '· '.$solicitud->solicitante_cargo : '' }}</dd>
                    </div>
                    <div>
                        <dt class="inline font-medium text-gray-500">Medio:</dt>
                        <dd class="inline">{{ $solicitud->medio_texto }}
                            @if ($solicitud->registradaPorBodega()) <span class="text-gray-500">(registrada por {{ $solicitud->usuario->name }})</span> @endif</dd>
                    </div>
                </dl>
                @if ($solicitud->comentario)
                    <div class="sm:col-span-2">
                        <dt class="font-medium text-gray-500">Comentario:</dt>
                        <dd class="mt-1 whitespace-pre-line">{{ $solicitud->comentario }}</dd>
                    </div>
                @endif
            </div>

            {{-- Resultado de la revisión --}}
            @if ($revisada)
                <div @class([
                    'rounded-lg border p-5 text-sm shadow-sm',
                    'border-green-200 bg-green-50 text-green-800' => $aprobada,
                    'border-red-200 bg-red-50 text-red-800' => ! $aprobada,
                ])>
                    <p class="font-semibold">
                        {{ $aprobada ? 'Solicitud aprobada' : 'Solicitud rechazada' }}
                        el {{ $solicitud->revisada_at->format('d-m-Y H:i') }} por {{ $solicitud->revisadaPor?->name ?? '—' }}.
                    </p>
                    @if ($solicitud->observacion_revision)
                        <p class="mt-1 whitespace-pre-line">{{ $aprobada ? 'Observación: ' : 'Motivo: ' }}{{ $solicitud->observacion_revision }}</p>
                    @endif
                    @if ($solicitud->estado === 'aprobada')
                        <p class="mt-1 text-xs">La bodega preparará la entrega; recibirá el acta de entrega al retirar los insumos.</p>
                    @elseif ($solicitud->estado === 'parcial')
                        <p class="mt-1">Entregada en parte: quedan <strong>{{ $n($solicitud->total_saldo) }}</strong> unidades por entregar.</p>
                    @elseif ($solicitud->estado === 'entregada')
                        <p class="mt-1">Entregada completa.</p>
                    @elseif ($solicitud->estado === 'cerrada')
                        <p class="mt-1">
                            Saldo cerrado el {{ $solicitud->saldo_cerrado_at?->format('d-m-Y H:i') }} por {{ $solicitud->saldoCerradoPor?->name ?? '—' }}:
                            lo que faltaba ({{ $n($solicitud->total_saldo) }} unidades) no se entregará. Motivo: {{ $solicitud->motivo_cierre_saldo }}
                        </p>
                    @endif
                </div>
            @elseif ($solicitud->estado === 'cancelada')
                <div class="rounded-lg border border-gray-200 bg-gray-50 p-5 text-sm text-gray-700 shadow-sm">
                    Solicitud cancelada por quien la registró el {{ $solicitud->cancelada_at?->format('d-m-Y H:i') }}.
                </div>
            @endif

            {{-- Detalle (con cantidades a aprobar si la bodega la está revisando) --}}
            @if ($revisar)
                <form method="POST" action="{{ route('solicitudes.aprobar', $solicitud) }}" id="form-aprobar">
                    @csrf
            @endif

            <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                @if ($revisar)
                    <div class="border-b border-gray-100 px-4 py-3 text-sm text-gray-600">
                        Indique cuánto aprueba de cada producto (puede ser menos de lo pedido, o 0). El stock se descuenta recién al emitir el acta de entrega.
                    </div>
                @endif
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">#</th>
                            <th class="px-4 py-3">Producto</th>
                            <th class="px-4 py-3">Unidad</th>
                            <th class="px-4 py-3 text-right">Solicitado</th>
                            @if ($revisar)
                                <th class="px-4 py-3 text-right">Stock actual</th>
                                <th class="w-36 px-4 py-3 text-right">Aprobar</th>
                            @elseif ($aprobada)
                                <th class="px-4 py-3 text-right">Aprobado</th>
                                <th class="px-4 py-3 text-right">Entregado</th>
                                <th class="px-4 py-3 text-right">Por entregar</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($solicitud->detalles as $i => $detalle)
                            <tr>
                                <td class="px-4 py-2 text-gray-500">{{ $i + 1 }}</td>
                                <td class="px-4 py-2">
                                    {{ $detalle->producto->nombre }}
                                    <div class="text-xs text-gray-500">{{ $detalle->producto->categoria?->nombre }}</div>
                                </td>
                                <td class="px-4 py-2">{{ $detalle->producto->unidad_medida }}</td>
                                <td class="px-4 py-2 text-right font-semibold">{{ $n($detalle->cantidad_solicitada) }}</td>
                                @if ($revisar)
                                    @php($stock = $detalle->producto->stock_actual)
                                    <td @class(['px-4 py-2 text-right', 'font-semibold text-red-600' => $stock < $detalle->cantidad_solicitada])>
                                        {{ $n($stock) }}
                                    </td>
                                    <td class="px-4 py-2 text-right">
                                        <input type="number" autocomplete="off" name="aprobadas[{{ $detalle->id }}]" min="0" max="{{ $detalle->cantidad_solicitada }}" step="1" required
                                               value="{{ old('aprobadas.'.$detalle->id, $detalle->cantidad_solicitada) }}"
                                               class="w-24 rounded-md border-gray-300 text-right shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                        <x-input-error :messages="$errors->get('aprobadas.'.$detalle->id)" class="mt-1" />
                                    </td>
                                @elseif ($aprobada)
                                    <td @class(['px-4 py-2 text-right font-semibold', 'text-amber-700' => $detalle->cantidad_aprobada < $detalle->cantidad_solicitada])>
                                        {{ $n($detalle->cantidad_aprobada) }}
                                    </td>
                                    <td class="px-4 py-2 text-right">{{ $n($detalle->cantidad_entregada) }}</td>
                                    <td @class(['px-4 py-2 text-right', 'font-semibold text-indigo-700' => $detalle->saldo > 0 && $solicitud->porEntregar(),
                                        'text-gray-400 line-through' => $detalle->saldo > 0 && $solicitud->estado === 'cerrada'])>
                                        {{ $n($detalle->saldo) }}
                                        @if ($despachar && $detalle->saldo > 0)
                                            <div @class(['text-xs font-normal', 'text-red-600' => $detalle->producto->stock_actual < $detalle->saldo, 'text-gray-500' => $detalle->producto->stock_actual >= $detalle->saldo])>
                                                stock {{ $n($detalle->producto->stock_actual) }}
                                            </div>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-gray-50 font-semibold">
                        <tr>
                            <td colspan="3" class="px-4 py-2 text-right">Total</td>
                            <td class="px-4 py-2 text-right">{{ $n($solicitud->total_solicitado) }}</td>
                            @if ($revisar)
                                <td colspan="2"></td>
                            @elseif ($aprobada)
                                <td class="px-4 py-2 text-right">{{ $n($solicitud->total_aprobado) }}</td>
                                <td class="px-4 py-2 text-right">{{ $n($solicitud->total_entregado) }}</td>
                                <td class="px-4 py-2 text-right">{{ $n($solicitud->total_saldo) }}</td>
                            @endif
                        </tr>
                    </tfoot>
                </table>
            </div>

            @if ($revisar)
                    <div class="mt-6 bg-white p-6 shadow-sm sm:rounded-lg">
                        <x-input-label for="observacion" value="Observación para el solicitante (opcional)" />
                        <x-textarea-input id="observacion" name="observacion" class="mt-1 block w-full" rows="2"
                                          placeholder="Ej: se aprueba la mitad del papel por stock; el resto el próximo mes.">{{ old('observacion') }}</x-textarea-input>
                        <div class="mt-4 flex justify-end">
                            <x-primary-button>Aprobar solicitud</x-primary-button>
                        </div>
                    </div>
                </form>

                <form method="POST" action="{{ route('solicitudes.rechazar', $solicitud) }}" class="bg-white p-6 shadow-sm sm:rounded-lg">
                    @csrf
                    <h3 class="mb-1 font-semibold text-gray-800">Rechazar solicitud</h3>
                    <p class="mb-3 text-sm text-gray-600">Si no se entregará nada. El solicitante verá el motivo.</p>
                    <x-textarea-input name="motivo_rechazo" class="block w-full" rows="2" placeholder="Motivo del rechazo">{{ old('motivo_rechazo') }}</x-textarea-input>
                    <x-input-error :messages="$errors->get('motivo_rechazo')" class="mt-2" />
                    <div class="mt-4 flex justify-end">
                        <x-danger-button data-confirmar="¿Rechazar la solicitud {{ $solicitud->folio }}?" data-confirmar-boton="Sí, rechazar" data-confirmar-tipo="peligro">Rechazar solicitud</x-danger-button>
                    </div>
                </form>
            @endif

            {{-- Actas de entrega con que se despachó --}}
            @if ($aprobada)
                <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                    <div class="border-b border-gray-100 px-4 py-3">
                        <h3 class="font-semibold text-gray-800">Actas de entrega</h3>
                    </div>
                    @if ($solicitud->salidas->isEmpty())
                        <p class="px-4 py-6 text-center text-sm text-gray-500">Aún no se ha entregado nada de esta solicitud.</p>
                    @else
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                <tr>
                                    <th class="px-4 py-3">Folio</th>
                                    <th class="px-4 py-3">Fecha</th>
                                    <th class="px-4 py-3">Recibió</th>
                                    <th class="px-4 py-3 text-right">Unidades</th>
                                    <th class="px-4 py-3">Estado</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($solicitud->salidas as $salida)
                                    <tr @class(['text-gray-400' => $salida->estaAnulada()])>
                                        <td class="whitespace-nowrap px-4 py-2 font-mono font-semibold">
                                            @can('ver')
                                                <a href="{{ route('salidas.show', $salida) }}" class="text-indigo-600 hover:text-indigo-900">{{ $salida->folio }}</a>
                                            @else
                                                {{ $salida->folio }}
                                            @endcan
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-2">{{ $salida->fecha->format('d-m-Y H:i') }}</td>
                                        <td class="px-4 py-2">{{ $salida->recibido_por_nombre }}</td>
                                        <td class="px-4 py-2 text-right">{{ $n($salida->total_unidades) }}</td>
                                        <td class="px-4 py-2"><x-estado-acta :estado="$salida->estado" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @if ($solicitud->salidas->contains(fn ($s) => $s->estaAnulada()))
                            <p class="px-4 py-2 text-xs text-gray-500">Las actas anuladas no cuentan como entregado: esas unidades volvieron al saldo.</p>
                        @endif
                    @endif
                </div>
            @endif

            {{-- Cerrar saldo: lo que falta ya no se entregará --}}
            @if ($despachar)
                <form method="POST" action="{{ route('solicitudes.cerrar-saldo', $solicitud) }}" class="bg-white p-6 text-sm shadow-sm sm:rounded-lg">
                    @csrf
                    <h3 class="mb-1 font-semibold text-gray-800">Cerrar saldo</h3>
                    <p class="mb-3 text-gray-600">Si lo que falta ({{ $n($solicitud->total_saldo) }} unidades) ya no se va a entregar. El solicitante verá el motivo.</p>
                    <div class="flex flex-wrap items-start gap-3">
                        <x-text-input name="motivo_cierre" class="min-w-0 flex-1" :value="old('motivo_cierre')" placeholder="Ej: producto descontinuado, ya no lo necesitan..." />
                        <x-danger-button data-confirmar="¿Cerrar el saldo de la solicitud {{ $solicitud->folio }}?" data-confirmar-detalle="Lo que falta ya no se entregará." data-confirmar-boton="Sí, cerrar saldo" data-confirmar-tipo="peligro">Cerrar saldo</x-danger-button>
                    </div>
                    <x-input-error :messages="$errors->get('motivo_cierre')" class="mt-2" />
                </form>
            @endif

            @can('cancelar-solicitud', $solicitud)
                <form method="POST" action="{{ route('solicitudes.cancelar', $solicitud) }}"
                      class="flex flex-wrap items-center justify-between gap-3 bg-white p-6 text-sm shadow-sm sm:rounded-lg">
                    @csrf
                    <p class="text-gray-600">¿Ya no la necesita? Puede cancelarla mientras la bodega no la haya revisado.</p>
                    <x-danger-button data-confirmar="¿Cancelar la solicitud {{ $solicitud->folio }}?" data-confirmar-boton="Sí, cancelarla" data-confirmar-tipo="peligro">Cancelar solicitud</x-danger-button>
                </form>
            @endcan

            <div class="flex justify-between">
                <a href="{{ route('solicitudes.index') }}" class="text-sm text-indigo-600 hover:text-indigo-900">&larr; Volver a solicitudes</a>
                @can('solicitar')
                    <a href="{{ route('solicitudes.create') }}" class="text-sm text-indigo-600 hover:text-indigo-900">Nueva solicitud &rarr;</a>
                @endcan
            </div>
        </div>
    </div>
</x-app-layout>
