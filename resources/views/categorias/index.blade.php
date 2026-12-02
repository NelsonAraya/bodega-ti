<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Categorías</h2>
            @can('operar')
                <a href="{{ route('categorias.create') }}"><x-primary-button type="button">+ Nueva categoría</x-primary-button></a>
            @endcan
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
            <x-flash />

            <form method="GET" class="mb-4 flex flex-wrap gap-2">
                <x-text-input name="q" value="{{ request('q') }}" placeholder="Buscar por nombre..." class="w-full sm:w-80" />
                <x-select-input name="tipo_categoria_id">
                    <option value="">Todos los tipos</option>
                    @foreach ($tipos as $tipo)
                        <option value="{{ $tipo->id }}" @selected(request('tipo_categoria_id') == $tipo->id)>{{ $tipo->nombre }}</option>
                    @endforeach
                </x-select-input>
                <x-secondary-button type="submit">Buscar</x-secondary-button>
            </form>

            <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Nombre</th>
                            <th class="px-4 py-3">Tipo</th>
                            <th class="px-4 py-3">Descripción</th>
                            <th class="px-4 py-3 text-center">Productos</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($categorias as $categoria)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $categoria->nombre }}</td>
                                <td class="px-4 py-3">
                                    <div class="text-gray-800">{{ $categoria->tipoCategoria?->nombre ?? '—' }}</div>
                                    <x-tipo-categoria :tipo="$categoria->tipoCategoria" class="mt-0.5" />
                                </td>
                                <td class="px-4 py-3 text-gray-600">{{ $categoria->descripcion }}</td>
                                <td class="px-4 py-3 text-center">{{ $categoria->productos_count }}</td>
                                <td class="px-4 py-3"><x-estado-badge :activo="$categoria->activo" /></td>
                                <td class="px-4 py-3">
                                    <x-acciones-fila :editar="route('categorias.edit', $categoria)"
                                                     :eliminar="route('categorias.destroy', $categoria)"
                                                     :nombre="$categoria->nombre" />
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">No hay categorías registradas.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $categorias->links() }}</div>
        </div>
    </div>
</x-app-layout>
