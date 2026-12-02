<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Tipos de categoría</h2>
            <a href="{{ route('tipos-categoria.create') }}"><x-primary-button type="button">+ Nuevo tipo</x-primary-button></a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
            <x-flash />

            <p class="mb-4 text-sm text-gray-600">
                Agrupan las categorías. Los tipos que <strong>cuentan como insumo</strong> suman en el consumo del informe mensual;
                los demás (computadores, celulares, etc.) se informan aparte para no mezclarse con papel, tinta y tóner.
            </p>

            <form method="GET" class="mb-4 flex gap-2">
                <x-text-input name="q" value="{{ request('q') }}" placeholder="Buscar por nombre..." class="w-full sm:w-80" />
                <x-secondary-button type="submit">Buscar</x-secondary-button>
            </form>

            <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Nombre</th>
                            <th class="px-4 py-3">En el informe</th>
                            <th class="px-4 py-3">Descripción</th>
                            <th class="px-4 py-3 text-center">Categorías</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($tipos as $tipo)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $tipo->nombre }}</td>
                                <td class="px-4 py-3"><x-tipo-categoria :tipo="$tipo" /></td>
                                <td class="px-4 py-3 text-gray-600">{{ $tipo->descripcion }}</td>
                                <td class="px-4 py-3 text-center">{{ $tipo->categorias_count }}</td>
                                <td class="px-4 py-3"><x-estado-badge :activo="$tipo->activo" /></td>
                                <td class="px-4 py-3">
                                    <x-acciones-fila :editar="route('tipos-categoria.edit', $tipo)"
                                                     :eliminar="route('tipos-categoria.destroy', $tipo)"
                                                     :nombre="$tipo->nombre" />
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">No hay tipos de categoría registrados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $tipos->links() }}</div>
        </div>
    </div>
</x-app-layout>
