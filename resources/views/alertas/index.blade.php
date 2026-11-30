@php($n = fn ($v) => number_format((int) $v, 0, ',', '.'))
<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">Alertas de stock · Reposición</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
            <form method="GET" class="flex flex-wrap items-end gap-2">
                <div>
                    <x-input-label value="Categoría" class="text-xs" />
                    <x-select-input name="categoria_id">
                        <option value="">Todas</option>
                        @foreach ($categorias as $categoria)
                            <option value="{{ $categoria->id }}" @selected(request('categoria_id') == $categoria->id)>{{ $categoria->nombre }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <label class="inline-flex items-center gap-2 py-2 text-sm text-gray-700">
                    <input type="checkbox" name="agotados" value="1" @checked(request('agotados')) class="rounded border-gray-300 text-indigo-600">
                    Solo agotados
                </label>
                <x-secondary-button type="submit">Filtrar</x-secondary-button>
                <x-boton-excel class="ms-auto" />
            </form>

            @if ($productos->isEmpty())
                <div class="rounded-lg border border-green-200 bg-green-50 p-6 text-sm text-green-800">
                    @if (request()->hasAny(['categoria_id', 'agotados']))
                        No hay productos en alerta con los filtros aplicados.
                    @else
                        Todo el stock está sobre el mínimo. No hay productos que reponer.
                    @endif
                </div>
            @else
                <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Estado</th>
                                <th class="px-4 py-3">Código</th>
                                <th class="px-4 py-3">Producto</th>
                                <th class="px-4 py-3">Categoría</th>
                                <th class="px-4 py-3 text-right">Stock</th>
                                <th class="px-4 py-3 text-right">Mínimo</th>
                                <th class="px-4 py-3 text-right">Faltan para el mínimo</th>
                                <th class="px-4 py-3 text-right">Consumo {{ $dias }} días</th>
                                <th class="px-4 py-3">Último ingreso</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($productos as $p)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3"><x-nivel-stock :producto="$p" /></td>
                                    <td class="whitespace-nowrap px-4 py-3 font-mono text-xs">{{ $p->codigo }}</td>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-gray-900">{{ $p->nombre }}</div>
                                        @if ($p->impresora_compatible)
                                            <div class="text-xs text-gray-500">Impresora: {{ $p->impresora_compatible }}</div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-gray-600">{{ $p->categoria?->nombre ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right font-semibold text-red-600">{{ $n($p->stock_actual) }} <span class="text-xs font-normal text-gray-500">{{ $p->unidad_medida }}</span></td>
                                    <td class="px-4 py-3 text-right text-gray-600">{{ $n($p->stock_minimo) }}</td>
                                    <td class="px-4 py-3 text-right font-semibold">{{ $p->faltante ? $n($p->faltante) : '—' }}</td>
                                    <td class="px-4 py-3 text-right">{{ $n($consumo[$p->id] ?? 0) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">{{ isset($ultimoIngreso[$p->id]) ? \Illuminate\Support\Carbon::parse($ultimoIngreso[$p->id])->format('d-m-Y') : 'Nunca' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <a href="{{ route('kardex.productos', ['producto_id' => $p->id]) }}" class="text-indigo-600 hover:text-indigo-900">Kardex</a>
                                        @can('operar')
                                            <a href="{{ route('entradas.create') }}" class="ms-3 text-indigo-600 hover:text-indigo-900">Registrar ingreso</a>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <p class="text-xs text-gray-500">
                Se listan los productos activos con stock igual o menor a su stock mínimo. Los productos con mínimo 0 no generan alerta;
                el mínimo se define en Mantenedores → Productos. "Consumo {{ $dias }} días" es lo entregado a centros de costo en ese período
                (descontando anulaciones) y sirve de referencia para la cantidad a comprar.
            </p>
        </div>
    </div>
</x-app-layout>
