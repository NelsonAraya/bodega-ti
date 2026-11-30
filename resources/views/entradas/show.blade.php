<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                Acta de recepción <span class="font-mono">{{ $entrada->folio }}</span>
                <x-estado-acta :estado="$entrada->estado" class="ms-2 align-middle" />
            </h2>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('entradas.acta', $entrada) }}" target="_blank"><x-primary-button type="button">Ver / imprimir acta PDF</x-primary-button></a>
                <a href="{{ route('entradas.acta', [$entrada, 'descargar' => 1]) }}"><x-secondary-button type="button">Descargar PDF</x-secondary-button></a>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-5xl space-y-6 sm:px-6 lg:px-8">
            <x-flash />

            <div class="grid gap-6 bg-white p-6 text-sm shadow-sm sm:grid-cols-2 sm:rounded-lg">
                <dl class="space-y-2">
                    <div><dt class="inline font-medium text-gray-500">Fecha de recepción:</dt> <dd class="inline">{{ $entrada->fecha->format('d-m-Y H:i') }}</dd></div>
                    <div><dt class="inline font-medium text-gray-500">Documento:</dt> <dd class="inline">{{ $entrada->tipo_documento }} {{ $entrada->numero_documento ? 'N° '.$entrada->numero_documento : '' }}</dd></div>
                    <div><dt class="inline font-medium text-gray-500">Proveedor:</dt> <dd class="inline">{{ $entrada->proveedor?->razon_social ?? '—' }}</dd></div>
                </dl>
                <dl class="space-y-2">
                    <div>
                        <dt class="inline font-medium text-gray-500">Entrega:</dt>
                        <dd class="inline">{{ $entrada->entregado_por_nombre }}
                            {{ $entrada->entregado_por_rut ? '· '.\App\Support\Rut::formatear($entrada->entregado_por_rut) : '' }}
                            {{ $entrada->entregado_por_cargo ? '· '.$entrada->entregado_por_cargo : '' }}</dd>
                    </div>
                    <div>
                        <dt class="inline font-medium text-gray-500">Recibe en bodega:</dt>
                        <dd class="inline">{{ $entrada->usuario->name }}{{ $entrada->usuario->cargo ? ' · '.$entrada->usuario->cargo : '' }}</dd>
                    </div>
                    <div><dt class="inline font-medium text-gray-500">Registrado el:</dt> <dd class="inline">{{ $entrada->created_at->format('d-m-Y H:i') }}</dd></div>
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
                            <th class="px-4 py-3 text-right">Precio unit.</th>
                            <th class="px-4 py-3 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($entrada->detalles as $i => $detalle)
                            <tr>
                                <td class="px-4 py-2 text-gray-500">{{ $i + 1 }}</td>
                                <td class="px-4 py-2 font-mono text-xs">{{ $detalle->producto->codigo }}</td>
                                <td class="px-4 py-2">{{ $detalle->producto->nombre }}</td>
                                <td class="px-4 py-2">{{ $detalle->producto->unidad_medida }}</td>
                                <td class="px-4 py-2 text-right font-semibold">{{ number_format($detalle->cantidad, 0, ',', '.') }}</td>
                                <td class="px-4 py-2 text-right">{{ $detalle->precio_unitario !== null ? '$ '.number_format($detalle->precio_unitario, 0, ',', '.') : '—' }}</td>
                                <td class="px-4 py-2 text-right">{{ $detalle->subtotal !== null ? '$ '.number_format($detalle->subtotal, 0, ',', '.') : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-gray-50 font-semibold">
                        <tr>
                            <td colspan="4" class="px-4 py-2 text-right">Total</td>
                            <td class="px-4 py-2 text-right">{{ number_format($entrada->total_unidades, 0, ',', '.') }}</td>
                            <td></td>
                            <td class="px-4 py-2 text-right">{{ $entrada->monto_total !== null ? '$ '.number_format($entrada->monto_total, 0, ',', '.') : '—' }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            @if ($entrada->observaciones)
                <div class="bg-white p-6 text-sm shadow-sm sm:rounded-lg">
                    <h3 class="mb-1 font-medium text-gray-500">Observaciones</h3>
                    <p class="whitespace-pre-line">{{ $entrada->observaciones }}</p>
                </div>
            @endif

            @if ($esperando->isNotEmpty())
                <div class="overflow-x-auto rounded-lg border border-amber-200 bg-white shadow-sm">
                    <div class="border-b border-amber-100 bg-amber-50 px-4 py-3">
                        <h3 class="font-semibold text-amber-900">Solicitudes aprobadas esperando estos productos</h3>
                        <p class="text-xs text-amber-800">Las más antiguas primero. Despáchelas para emitir el acta de entrega asociada.</p>
                    </div>
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Solicitud</th>
                                <th class="px-4 py-3">Fecha</th>
                                <th class="px-4 py-3">Centro de costo</th>
                                <th class="px-4 py-3">Espera (de esta entrada)</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($esperando as $sol)
                                <tr>
                                    <td class="whitespace-nowrap px-4 py-2 font-mono font-semibold">
                                        <a href="{{ route('solicitudes.show', $sol) }}" class="text-indigo-600 hover:text-indigo-900">{{ $sol->folio }}</a>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-2">{{ $sol->fecha->format('d-m-Y') }}</td>
                                    <td class="px-4 py-2">{{ $sol->departamento->nombre }}</td>
                                    <td class="px-4 py-2">
                                        {{ $sol->detalles->filter(fn ($d) => $d->saldo > 0 && in_array($d->producto_id, $productoIds))
                                            ->map(fn ($d) => $d->producto->nombre.': '.$d->saldo)->join(' · ') }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-2 text-right">
                                        <a href="{{ route('salidas.create', ['solicitud' => $sol->id]) }}" class="font-medium text-indigo-600 hover:text-indigo-900">Despachar &rarr;</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @include('actas._gestion', ['acta' => $entrada, 'rutas' => 'entradas', 'efectoAnulacion' => 'Se descontará del stock lo que ingresó con esta acta.'])

            <div class="flex justify-between">
                <a href="{{ route('entradas.index') }}" class="text-sm text-indigo-600 hover:text-indigo-900">&larr; Volver a entradas</a>
                @can('operar')
                    <a href="{{ route('entradas.create') }}" class="text-sm text-indigo-600 hover:text-indigo-900">Registrar otra entrada &rarr;</a>
                @endcan
            </div>
        </div>
    </div>
</x-app-layout>
