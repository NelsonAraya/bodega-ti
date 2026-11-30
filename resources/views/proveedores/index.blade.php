<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Proveedores</h2>
            @can('operar')
                <a href="{{ route('proveedores.create') }}"><x-primary-button type="button">+ Nuevo proveedor</x-primary-button></a>
            @endcan
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
            <x-flash />

            <form method="GET" class="mb-4 flex gap-2">
                <x-text-input name="q" value="{{ request('q') }}" placeholder="Buscar por razón social, RUT o contacto..." class="w-full sm:w-96" />
                <x-secondary-button type="submit">Buscar</x-secondary-button>
            </form>

            <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Razón social</th>
                            <th class="px-4 py-3">RUT</th>
                            <th class="px-4 py-3">Contacto</th>
                            <th class="px-4 py-3">Teléfono / Correo</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($proveedores as $proveedor)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $proveedor->razon_social }}</td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $proveedor->rut_formateado }}</td>
                                <td class="px-4 py-3">{{ $proveedor->contacto }}</td>
                                <td class="px-4 py-3 text-gray-600">
                                    {{ $proveedor->telefono }}
                                    @if ($proveedor->email)<div class="text-xs">{{ $proveedor->email }}</div>@endif
                                </td>
                                <td class="px-4 py-3"><x-estado-badge :activo="$proveedor->activo" /></td>
                                <td class="px-4 py-3">
                                    <x-acciones-fila :editar="route('proveedores.edit', $proveedor)"
                                                     :eliminar="route('proveedores.destroy', $proveedor)"
                                                     :nombre="$proveedor->razon_social" />
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">No hay proveedores registrados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $proveedores->links() }}</div>
        </div>
    </div>
</x-app-layout>
