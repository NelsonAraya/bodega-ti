<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Departamentos</h2>
            @can('operar')
                <a href="{{ route('areas.create') }}"><x-primary-button type="button">+ Nuevo departamento</x-primary-button></a>
            @endcan
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
            <x-flash />

            <form method="GET" class="mb-4 flex gap-2">
                <x-text-input name="q" value="{{ request('q') }}" placeholder="Buscar por nombre..." class="w-full sm:w-80" />
                <x-secondary-button type="submit">Buscar</x-secondary-button>
            </form>

            <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Nombre</th>
                            <th class="px-4 py-3">Descripción</th>
                            <th class="px-4 py-3 text-center">Centros de costo</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($areas as $area)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $area->nombre }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $area->descripcion }}</td>
                                <td class="px-4 py-3 text-center">
                                    <a href="{{ route('departamentos.index', ['area_id' => $area->id]) }}" class="text-indigo-600 hover:text-indigo-800">{{ $area->departamentos_count }}</a>
                                </td>
                                <td class="px-4 py-3"><x-estado-badge :activo="$area->activo" /></td>
                                <td class="px-4 py-3">
                                    <x-acciones-fila :editar="route('areas.edit', $area)"
                                                     :eliminar="route('areas.destroy', $area)"
                                                     :nombre="$area->nombre" />
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-8 text-center text-gray-500">No hay departamentos registrados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $areas->links() }}</div>
        </div>
    </div>
</x-app-layout>
