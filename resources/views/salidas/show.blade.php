<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                Acta de entrega <span class="font-mono">{{ $salida->folio }}</span>
                <x-estado-acta :estado="$salida->estado" class="ms-2 align-middle" />
            </h2>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('salidas.acta', $salida) }}" target="_blank"><x-primary-button type="button">Ver / imprimir acta PDF</x-primary-button></a>
                <a href="{{ route('salidas.acta', [$salida, 'descargar' => 1]) }}"><x-secondary-button type="button">Descargar PDF</x-secondary-button></a>
                @if ($salida->admiteCorreo())
                    @can('operar')
                        <x-secondary-button type="button" x-data x-on:click.prevent="$dispatch('open-modal', 'enviar-correo')">Enviar por correo</x-secondary-button>
                    @endcan
                @endif
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-5xl space-y-6 sm:px-6 lg:px-8">
            <x-flash />

            <div class="grid gap-6 bg-white p-6 text-sm shadow-sm sm:grid-cols-2 sm:rounded-lg">
                <dl class="space-y-2">
                    <div><dt class="inline font-medium text-gray-500">Fecha de entrega:</dt> <dd class="inline">{{ $salida->fecha->format('d-m-Y H:i') }}</dd></div>
                    <div><dt class="inline font-medium text-gray-500">Centro de costo:</dt> <dd class="inline">{{ $salida->departamento->nombre }}</dd></div>
                    @if ($salida->solicitud)
                        <div>
                            <dt class="inline font-medium text-gray-500">Según solicitud:</dt>
                            <dd class="inline">
                                <a href="{{ route('solicitudes.show', $salida->solicitud) }}" class="font-mono font-semibold text-indigo-600 hover:text-indigo-900">{{ $salida->solicitud->folio }}</a>
                                <span class="text-gray-500">· {{ $salida->solicitud->solicitante_nombre }} · {{ mb_strtolower($salida->solicitud->estado_texto) }}</span>
                            </dd>
                        </div>
                    @else
                        <div><dt class="inline font-medium text-gray-500">N° solicitud:</dt> <dd class="inline">{{ $salida->numero_solicitud ?: '—' }}</dd></div>
                    @endif
                    <div><dt class="inline font-medium text-gray-500">Motivo:</dt> <dd class="inline">{{ $salida->motivo ?: '—' }}</dd></div>
                </dl>
                <dl class="space-y-2">
                    <div>
                        <dt class="inline font-medium text-gray-500">Recibe:</dt>
                        <dd class="inline">{{ $salida->recibido_por_nombre }}
                            {{ $salida->recibido_por_rut ? '· '.\App\Support\Rut::formatear($salida->recibido_por_rut) : '' }}
                            {{ $salida->recibido_por_cargo ? '· '.$salida->recibido_por_cargo : '' }}</dd>
                    </div>
                    <div>
                        <dt class="inline font-medium text-gray-500">Entrega (bodega):</dt>
                        <dd class="inline">{{ $salida->usuario->name }}{{ $salida->usuario->cargo ? ' · '.$salida->usuario->cargo : '' }}</dd>
                    </div>
                    <div><dt class="inline font-medium text-gray-500">Registrado el:</dt> <dd class="inline">{{ $salida->created_at->format('d-m-Y H:i') }}</dd></div>
                </dl>
            </div>

            <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">#</th>
                            <th class="px-4 py-3">Código</th>
                            <th class="px-4 py-3">Producto</th>
                            <th class="px-4 py-3">Unidad</th>
                            <th class="px-4 py-3 text-right">Cantidad</th>
                            <th class="px-4 py-3 text-right">Valor ref.</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($salida->detalles as $i => $detalle)
                            <tr>
                                <td class="px-4 py-2 text-gray-500">{{ $i + 1 }}</td>
                                <td class="px-4 py-2 font-mono text-xs">{{ $detalle->producto->codigo }}</td>
                                <td class="px-4 py-2">{{ $detalle->producto->nombre }}</td>
                                <td class="px-4 py-2">{{ $detalle->producto->unidad_medida }}</td>
                                <td class="px-4 py-2 text-right font-semibold">{{ number_format($detalle->cantidad, 0, ',', '.') }}</td>
                                <td class="px-4 py-2 text-right">{{ $detalle->subtotal !== null ? '$ '.number_format($detalle->subtotal, 0, ',', '.') : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-gray-50 font-semibold">
                        <tr>
                            <td colspan="4" class="px-4 py-2 text-right">Total</td>
                            <td class="px-4 py-2 text-right">{{ number_format($salida->total_unidades, 0, ',', '.') }}</td>
                            <td class="px-4 py-2 text-right">{{ $salida->monto_total !== null ? '$ '.number_format($salida->monto_total, 0, ',', '.') : '—' }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            @if ($salida->observaciones)
                <div class="bg-white p-6 text-sm shadow-sm sm:rounded-lg">
                    <h3 class="mb-1 font-medium text-gray-500">Observaciones</h3>
                    <p class="whitespace-pre-line">{{ $salida->observaciones }}</p>
                </div>
            @endif

            @include('salidas._firma-qr')

            @include('salidas._correo')

            @include('actas._gestion', ['acta' => $salida, 'rutas' => 'salidas', 'efectoAnulacion' => 'Lo entregado volverá al stock de bodega.'
                .($salida->solicitud ? " Las unidades volverán a quedar por entregar en la solicitud {$salida->solicitud->folio}." : '')])

            <div class="flex justify-between">
                <a href="{{ route('salidas.index') }}" class="text-sm text-indigo-600 hover:text-indigo-900">&larr; Volver a salidas</a>
                @can('operar')
                    <a href="{{ route('salidas.create') }}" class="text-sm text-indigo-600 hover:text-indigo-900">Registrar otra salida &rarr;</a>
                @endcan
            </div>
        </div>
    </div>
</x-app-layout>
