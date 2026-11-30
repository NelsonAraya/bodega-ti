@php
    $n = fn ($v) => number_format((float) $v, 0, ',', '.');
    $estados = [
        'agotado' => ['bg-red-600 text-white', 'Agotado'],
        'critico' => ['bg-red-100 text-red-800', 'Menos de 30 días'],
        'atencion' => ['bg-orange-100 text-orange-800', '30 a 60 días'],
        'ok' => ['bg-green-100 text-green-800', 'Más de 60 días'],
        'sin_consumo' => ['bg-gray-100 text-gray-700', 'Sin consumo reciente'],
    ];
    $conteo = $filas->countBy('estado');
@endphp
<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">Reportes · Proyección de stock</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
            @include('reportes._pestanas')

            <form method="GET" class="flex flex-wrap items-end gap-2">
                <div>
                    <x-input-label value="Categoría" class="text-xs" />
                    <x-select-input name="categoria_id">
                        <option value="">Todas</option>
                        @foreach ($categorias as $c)
                            <option value="{{ $c->id }}" @selected(request('categoria_id') == $c->id)>{{ $c->nombre }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <x-secondary-button type="submit">Filtrar</x-secondary-button>
                <x-boton-excel class="ms-auto" />
            </form>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-stat-tile etiqueta="Agotados" :valor="$conteo['agotado'] ?? 0" />
                <x-stat-tile etiqueta="Se agotan en menos de 30 días" :valor="$conteo['critico'] ?? 0" />
                <x-stat-tile etiqueta="Se agotan en 30 a 60 días" :valor="$conteo['atencion'] ?? 0" />
                <x-stat-tile etiqueta="Cubiertos por más de 60 días" :valor="$conteo['ok'] ?? 0" />
            </div>

            <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Cobertura</th>
                            <th class="px-4 py-3">Producto</th>
                            <th class="px-4 py-3 text-right">Stock</th>
                            <th class="px-4 py-3 text-right">Consumo {{ $dias }} días</th>
                            <th class="px-4 py-3 text-right">Promedio mensual</th>
                            <th class="px-4 py-3 text-right">Alcanza para</th>
                            <th class="px-4 py-3">Se agotaría el</th>
                            <th class="px-4 py-3 text-right">Llega al mínimo en</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($filas as $f)
                            @php([$clase, $texto] = $estados[$f->estado])
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-2"><span class="inline-flex whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium {{ $clase }}">{{ $texto }}</span></td>
                                <td class="px-4 py-2">
                                    <a href="{{ route('kardex.productos', ['producto_id' => $f->producto->id]) }}" class="font-medium text-gray-900 hover:text-indigo-700">{{ $f->producto->nombre }}</a>
                                    <div class="text-xs text-gray-500">{{ $f->producto->categoria?->nombre }}</div>
                                </td>
                                <td class="whitespace-nowrap px-4 py-2 text-right font-semibold">{{ $n($f->producto->stock_actual) }} <span class="text-xs font-normal text-gray-500">{{ $f->producto->unidad_medida }}</span></td>
                                <td class="px-4 py-2 text-right">{{ $n($f->consumo) }}</td>
                                <td class="px-4 py-2 text-right">{{ number_format($f->mensual, 1, ',', '.') }}</td>
                                <td class="whitespace-nowrap px-4 py-2 text-right">
                                    @if ($f->estado === 'agotado')
                                        —
                                    @elseif ($f->dias_cobertura === null)
                                        <span class="text-gray-400">Sin estimación</span>
                                    @elseif ($f->dias_cobertura >= 60)
                                        {{ number_format($f->dias_cobertura / 30, 1, ',', '.') }} meses
                                    @else
                                        {{ $f->dias_cobertura }} días
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-2">{{ $f->fecha_agotamiento?->format('d-m-Y') ?? '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-2 text-right">
                                    @if ($f->dias_al_minimo === null)
                                        —
                                    @elseif ($f->dias_al_minimo === 0)
                                        <span class="font-medium text-red-700">Ya está en el mínimo</span>
                                    @elseif ($f->dias_al_minimo >= 60)
                                        {{ number_format($f->dias_al_minimo / 30, 1, ',', '.') }} meses
                                    @else
                                        {{ $f->dias_al_minimo }} días
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-8 text-center text-gray-500">No hay productos activos.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <p class="text-xs text-gray-500">
                La proyección usa el consumo de los últimos {{ $dias }} días (entregas a centros de costo menos anulaciones) como ritmo diario
                y estima para cuántos días alcanza el stock actual. Es una referencia: no considera compras en camino ni cambios de temporada.
            </p>
        </div>
    </div>
</x-app-layout>
