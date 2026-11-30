<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Salidas a centros de costo</h2>
            @can('operar')
                <a href="{{ route('salidas.create') }}"><x-primary-button type="button">+ Nueva salida</x-primary-button></a>
            @endcan
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
            <x-flash />

            <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
                <div>
                    <x-input-label value="Buscar" class="text-xs" />
                    <x-text-input name="q" value="{{ request('q') }}" placeholder="Folio, receptor, N° solicitud..." class="w-full sm:w-64" />
                </div>
                <div>
                    <x-input-label value="Centro de costo" class="text-xs" />
                    <x-select-input name="departamento_id">
                        <option value="">Todos</option>
                        @foreach ($departamentos as $departamento)
                            <option value="{{ $departamento->id }}" @selected(request('departamento_id') == $departamento->id)>{{ $departamento->nombre }}</option>
                        @endforeach
                    </x-select-input>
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
                        @foreach (\App\Models\Salida::ESTADOS as $valor => $texto)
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
                            <th class="px-4 py-3">Centro de costo</th>
                            <th class="px-4 py-3">Recibió</th>
                            <th class="px-4 py-3 text-center">Productos</th>
                            <th class="px-4 py-3 text-right">Unidades</th>
                            <th class="px-4 py-3">Entregó</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($salidas as $salida)
                            <tr class="hover:bg-gray-50">
                                <td class="whitespace-nowrap px-4 py-3 font-mono font-semibold text-gray-900">
                                    <a href="{{ route('salidas.show', $salida) }}" class="hover:text-indigo-700">{{ $salida->folio }}</a>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $salida->fecha->format('d-m-Y H:i') }}</td>
                                <td class="px-4 py-3">{{ $salida->departamento->nombre }}</td>
                                <td class="px-4 py-3">
                                    {{ $salida->recibido_por_nombre }}
                                    @if ($salida->recibido_por_cargo)<div class="text-xs text-gray-500">{{ $salida->recibido_por_cargo }}</div>@endif
                                </td>
                                <td class="px-4 py-3 text-center">{{ $salida->detalles_count }}</td>
                                <td class="px-4 py-3 text-right">{{ number_format($salida->total_unidades, 0, ',', '.') }}</td>
                                <td class="px-4 py-3">{{ $salida->usuario->name }}</td>
                                <td class="px-4 py-3"><x-estado-acta :estado="$salida->estado" /></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    <a href="{{ route('salidas.show', $salida) }}" class="text-indigo-600 hover:text-indigo-900">Ver</a>
                                    <a href="{{ route('salidas.acta', $salida) }}" target="_blank" class="ms-3 text-indigo-600 hover:text-indigo-900">Acta PDF</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-4 py-8 text-center text-gray-500">No hay salidas registradas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $salidas->links() }}</div>
        </div>
    </div>
</x-app-layout>
