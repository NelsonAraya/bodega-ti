<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Centros de costo</h2>
            @can('operar')
                <a href="{{ route('departamentos.create') }}"><x-primary-button type="button">+ Nuevo centro de costo</x-primary-button></a>
            @endcan
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
            <x-flash />

            <form method="GET" class="mb-4 flex flex-wrap gap-2">
                <x-text-input name="q" value="{{ request('q') }}" placeholder="Buscar por nombre, sigla o responsable..." class="w-full sm:w-80" />
                <x-select-input name="area_id">
                    <option value="">Todos los departamentos</option>
                    @foreach ($areas as $area)
                        <option value="{{ $area->id }}" @selected(request('area_id') == $area->id)>{{ $area->nombre }}</option>
                    @endforeach
                </x-select-input>
                <x-secondary-button type="submit">Buscar</x-secondary-button>
            </form>

            <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Nombre</th>
                            <th class="px-4 py-3">Sigla</th>
                            <th class="px-4 py-3">Departamento</th>
                            <th class="px-4 py-3">Responsable</th>
                            <th class="px-4 py-3">Contacto</th>
                            <th class="px-4 py-3 text-center">Receptores</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($departamentos as $departamento)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $departamento->nombre }}</td>
                                <td class="px-4 py-3">{{ $departamento->sigla }}</td>
                                <td class="px-4 py-3">{{ $departamento->area?->nombre }}</td>
                                <td class="px-4 py-3">{{ $departamento->responsable }}</td>
                                <td class="px-4 py-3 text-gray-600">
                                    {{ $departamento->telefono }}
                                    @if ($departamento->email)<div class="text-xs">{{ $departamento->email }}</div>@endif
                                </td>
                                <td class="px-4 py-3 text-center">{{ $departamento->receptores_count }}</td>
                                <td class="px-4 py-3"><x-estado-badge :activo="$departamento->activo" /></td>
                                <td class="px-4 py-3">
                                    <x-acciones-fila :kardex="route('kardex.departamentos', ['departamento_id' => $departamento->id])"
                                                     :editar="route('departamentos.edit', $departamento)"
                                                     :eliminar="route('departamentos.destroy', $departamento)"
                                                     :nombre="$departamento->nombre" />
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-8 text-center text-gray-500">No hay centros de costo registrados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $departamentos->links() }}</div>
        </div>
    </div>
</x-app-layout>
