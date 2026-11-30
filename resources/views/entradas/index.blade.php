<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Entradas a bodega</h2>
            @can('operar')
                <a href="{{ route('entradas.create') }}"><x-primary-button type="button">+ Nueva entrada</x-primary-button></a>
            @endcan
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
            <x-flash />

            <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
                <div>
                    <x-input-label value="Buscar" class="text-xs" />
                    <x-text-input name="q" value="{{ request('q') }}" placeholder="Folio, N° documento, proveedor..." class="w-full sm:w-72" />
                </div>
                <div>
                    <x-input-label value="Desde" class="text-xs" />
                    <x-text-input type="date" name="desde" value="{{ request('desde') }}" />
                </div>
                <div>
                    <x-input-label value="Hasta" class="text-xs" />
                    <x-text-input type="date" name="hasta" value="{{ request('hasta') }}" />
                </div>
                <div>
                    <x-input-label value="Estado" class="text-xs" />
                    <x-select-input name="estado">
                        <option value="">Todos</option>
                        @foreach (\App\Models\Entrada::ESTADOS as $valor => $texto)
                            <option value="{{ $valor }}" @selected(request('estado') === $valor)>{{ $texto }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <x-secondary-button type="submit">Filtrar</x-secondary-button>
                <x-boton-excel class="ms-auto" />
            </form>

            <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Folio</th>
                            <th class="px-4 py-3">Fecha</th>
                            <th class="px-4 py-3">Proveedor / Entrega</th>
                            <th class="px-4 py-3">Documento</th>
                            <th class="px-4 py-3 text-center">Productos</th>
                            <th class="px-4 py-3 text-right">Unidades</th>
                            <th class="px-4 py-3">Recibió</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($entradas as $entrada)
                            <tr class="hover:bg-gray-50">
                                <td class="whitespace-nowrap px-4 py-3 font-mono font-semibold text-gray-900">
                                    <a href="{{ route('entradas.show', $entrada) }}" class="hover:text-indigo-700">{{ $entrada->folio }}</a>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $entrada->fecha->format('d-m-Y H:i') }}</td>
                                <td class="px-4 py-3">
                                    <div>{{ $entrada->proveedor?->razon_social ?? '—' }}</div>
                                    <div class="text-xs text-gray-500">{{ $entrada->entregado_por_nombre }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    {{ $entrada->tipo_documento }}
                                    @if ($entrada->numero_documento)<div class="text-xs text-gray-500">N° {{ $entrada->numero_documento }}</div>@endif
                                </td>
                                <td class="px-4 py-3 text-center">{{ $entrada->detalles_count }}</td>
                                <td class="px-4 py-3 text-right">{{ number_format($entrada->total_unidades, 0, ',', '.') }}</td>
                                <td class="px-4 py-3">{{ $entrada->usuario->name }}</td>
                                <td class="px-4 py-3"><x-estado-acta :estado="$entrada->estado" /></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <a href="{{ route('entradas.show', $entrada) }}" class="text-indigo-600 hover:text-indigo-900">Ver</a>
                                    <a href="{{ route('entradas.acta', $entrada) }}" target="_blank" class="ms-3 text-indigo-600 hover:text-indigo-900">Acta PDF</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-4 py-8 text-center text-gray-500">No hay entradas registradas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $entradas->links() }}</div>
        </div>
    </div>
</x-app-layout>
