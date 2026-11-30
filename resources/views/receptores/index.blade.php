<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Receptores</h2>
            @can('operar')
                <a href="{{ route('receptores.create') }}"><x-primary-button type="button">+ Nuevo receptor</x-primary-button></a>
            @endcan
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
            <x-flash />

            <p class="mb-4 text-sm text-gray-600">Personas de cada centro de costo que reciben insumos y firman el acta de entrega.</p>

            <form method="GET" class="mb-4 flex flex-wrap gap-2">
                <x-text-input name="q" value="{{ request('q') }}" placeholder="Buscar por nombre, RUT o cargo..." class="w-full sm:w-80" />
                <x-select-input name="departamento_id">
                    <option value="">Todos los centros de costo</option>
                    @foreach ($departamentos as $departamento)
                        <option value="{{ $departamento->id }}" @selected(request('departamento_id') == $departamento->id)>{{ $departamento->nombre }}</option>
                    @endforeach
                </x-select-input>
                <x-secondary-button type="submit">Buscar</x-secondary-button>
            </form>

            <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Nombre</th>
                            <th class="px-4 py-3">RUT</th>
                            <th class="px-4 py-3">Cargo</th>
                            <th class="px-4 py-3">Centro de costo</th>
                            <th class="px-4 py-3">Contacto</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($receptores as $receptor)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $receptor->nombre }}</td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $receptor->rut_formateado }}</td>
                                <td class="px-4 py-3">{{ $receptor->cargo }}</td>
                                <td class="px-4 py-3">{{ $receptor->departamento->nombre }}</td>
                                <td class="px-4 py-3 text-gray-600">
                                    {{ $receptor->telefono }}
                                    @if ($receptor->email)<div class="text-xs">{{ $receptor->email }}</div>@endif
                                </td>
                                <td class="px-4 py-3"><x-estado-badge :activo="$receptor->activo" /></td>
                                <td class="px-4 py-3">
                                    <x-acciones-fila :editar="route('receptores.edit', $receptor)"
                                                     :eliminar="route('receptores.destroy', $receptor)"
                                                     :nombre="$receptor->nombre" />
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-gray-500">No hay receptores registrados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $receptores->links() }}</div>
        </div>
    </div>
</x-app-layout>
