<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Productos</h2>
            @can('operar')
                <a href="{{ route('productos.create') }}"><x-primary-button type="button">+ Nuevo producto</x-primary-button></a>
            @endcan
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
            <x-flash />

            <form method="GET" class="mb-4 flex flex-wrap items-center gap-2">
                <x-text-input name="q" value="{{ request('q') }}" placeholder="Buscar por nombre, código, modelo o impresora..." class="w-full sm:w-96" />
                <x-select-input name="categoria_id">
                    <option value="">Todas las categorías</option>
                    @foreach ($categorias as $categoria)
                        <option value="{{ $categoria->id }}" @selected(request('categoria_id') == $categoria->id)>{{ $categoria->nombre }}</option>
                    @endforeach
                </x-select-input>
                <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="bajo_stock" value="1" @checked(request('bajo_stock')) class="rounded border-gray-300 text-indigo-600">
                    Solo bajo stock mínimo
                </label>
                <x-secondary-button type="submit">Buscar</x-secondary-button>
            </form>

            <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Código</th>
                            <th class="px-4 py-3">Producto</th>
                            <th class="px-4 py-3">Categoría</th>
                            <th class="px-4 py-3">Unidad</th>
                            <th class="px-4 py-3 text-right">Stock</th>
                            <th class="px-4 py-3 text-right">Mínimo</th>
                            <th class="px-4 py-3">Estado</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($productos as $producto)
                            <tr class="hover:bg-gray-50">
                                <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-gray-600">{{ $producto->codigo }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-gray-900">{{ $producto->nombre }}</div>
                                    @if ($producto->marca || $producto->modelo || $producto->color)
                                        <div class="text-xs text-gray-500">{{ collect([$producto->marca, $producto->modelo, $producto->color])->filter()->join(' · ') }}</div>
                                    @endif
                                    @if ($producto->impresora_compatible)
                                        <div class="text-xs text-gray-500">Impresora: {{ $producto->impresora_compatible }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">{{ $producto->categoria->nombre }}</td>
                                <td class="px-4 py-3">{{ $producto->unidad_medida }}</td>
                                <td class="px-4 py-3 text-right font-semibold {{ $producto->bajo_stock ? 'text-red-600' : 'text-gray-900' }}">
                                    {{ number_format($producto->stock_actual, 0, ',', '.') }}
                                </td>
                                <td class="px-4 py-3 text-right text-gray-600">{{ number_format($producto->stock_minimo, 0, ',', '.') }}</td>
                                <td class="px-4 py-3"><x-estado-badge :activo="$producto->activo" /></td>
                                <td class="px-4 py-3">
                                    <x-acciones-fila :kardex="route('kardex.productos', ['producto_id' => $producto->id])"
                                                     :editar="route('productos.edit', $producto)"
                                                     :eliminar="route('productos.destroy', $producto)"
                                                     :nombre="$producto->nombre" />
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-8 text-center text-gray-500">No hay productos registrados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $productos->links() }}</div>
        </div>
    </div>
</x-app-layout>
