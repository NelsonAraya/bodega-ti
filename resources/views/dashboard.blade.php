<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">Bodega TI · {{ config('bodega.sigla') }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
            @php
                $n = fn ($v) => number_format((int) round($v), 0, ',', '.');
                $pesos = fn ($v) => '$ '.number_format((float) $v, 0, ',', '.');
                $variacion = function ($actual, $anterior) {
                    if ($anterior <= 0) return null;
                    $pct = ($actual - $anterior) / $anterior * 100;
                    return ($pct >= 0 ? '+' : '−').number_format(abs($pct), 0, ',', '.').'% vs mes anterior';
                };
            @endphp

            {{-- Indicadores del mes --}}
            <div>
                <h3 class="mb-2 text-sm font-medium text-gray-500">{{ ucfirst(now()->translatedFormat('F Y')) }} · insumos</h3>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <x-stat-tile etiqueta="Actas de entrega" :valor="$n($mes->actas)" :href="route('salidas.index')"
                                 :nota="'Mes anterior: '.$n($mesAnterior->actas)" />
                    <x-stat-tile etiqueta="Insumos entregados" :valor="$n($mes->unidades)" :href="Gate::allows('administrar') ? route('reportes.consumo', ['periodo' => 'mes_actual']) : null"
                                 :nota="$variacion($mes->unidades, $mesAnterior->unidades) ?? 'Mes anterior: '.$n($mesAnterior->unidades)" />
                    <x-stat-tile etiqueta="Valor estimado de insumos" :valor="$pesos($mes->valor)" :href="Gate::allows('administrar') ? route('reportes.consumo', ['periodo' => 'mes_actual', 'metrica' => 'valor']) : null"
                                 :nota="'Mes anterior: '.$pesos($mesAnterior->valor)" />
                    <x-stat-tile etiqueta="Productos en alerta" :valor="$n($totalAlertas)" :href="route('alertas.stock')"
                                 :nota="$totalAgotados ? $n($totalAgotados).' agotado(s)' : 'ninguno agotado'"
                                 :class="$totalAlertas > 0 ? 'ring-1 ring-red-200' : ''" />
                </div>
            </div>

            {{-- Gráficos --}}
            <div class="grid gap-6 lg:grid-cols-2">
                <section class="rounded-lg bg-white shadow-sm">
                    <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
                        <div>
                            <h3 class="font-semibold text-gray-800">Insumos entregados por mes</h3>
                            <p class="text-xs text-gray-500">Últimos 6 meses · unidades (sin equipos)</p>
                        </div>
                        @can('administrar')
                            <a href="{{ route('reportes.consumo') }}" class="text-sm text-indigo-600 hover:text-indigo-900">Ver reportes &rarr;</a>
                        @endcan
                    </div>
                    <div class="p-5" style="height: 260px">
                        <canvas role="img" aria-label="Gráfico de columnas: unidades entregadas por mes, últimos 6 meses"
                                data-grafico="{{ json_encode(['tipo' => 'barras', 'etiquetas' => $meses->pluck('etiqueta'), 'valores' => $meses->pluck('unidades')]) }}"></canvas>
                    </div>
                </section>

                <section class="rounded-lg bg-white shadow-sm">
                    <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
                        <div>
                            <h3 class="font-semibold text-gray-800">Centros de costo con más consumo</h3>
                            <p class="text-xs text-gray-500">Top 5 · últimos 12 meses · unidades de insumos</p>
                        </div>
                        @can('administrar')
                            <a href="{{ route('reportes.consumo') }}" class="text-sm text-indigo-600 hover:text-indigo-900">Ranking completo &rarr;</a>
                        @endcan
                    </div>
                    @if ($topDepartamentos->isEmpty())
                        <div class="p-8 text-center text-sm text-gray-500">Aún no hay entregas registradas.</div>
                    @else
                        <div class="p-5" style="height: 260px">
                            <canvas role="img" aria-label="Gráfico de barras: top 5 centros de costo por consumo"
                                    data-grafico="{{ json_encode(['tipo' => 'barras-h', 'etiquetas' => $topDepartamentos->pluck('nombre'), 'valores' => $topDepartamentos->pluck('unidades')]) }}"></canvas>
                        </div>
                    @endif
                </section>
            </div>

            <div class="rounded-lg bg-white shadow-sm {{ $totalAlertas ? 'ring-1 ring-red-200' : '' }}">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-5 py-4">
                    <div>
                        <h3 class="font-semibold text-gray-800">Alertas de stock mínimo</h3>
                        @if ($totalAlertas)
                            <p class="text-sm text-red-700">
                                {{ $totalAlertas }} {{ $totalAlertas === 1 ? 'producto requiere' : 'productos requieren' }} reposición
                                @if ($totalAgotados) · <strong>{{ $totalAgotados }} {{ $totalAgotados === 1 ? 'agotado' : 'agotados' }}</strong> @endif
                            </p>
                        @endif
                    </div>
                    <a href="{{ route('alertas.stock') }}" class="text-sm text-indigo-600 hover:text-indigo-900">Ver listado de reposición &rarr;</a>
                </div>
                <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-100 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-5 py-2">Estado</th>
                            <th class="px-5 py-2">Producto</th>
                            <th class="px-5 py-2">Categoría</th>
                            <th class="px-5 py-2 text-right">Stock</th>
                            <th class="px-5 py-2 text-right">Mínimo</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($bajoStock as $producto)
                            <tr>
                                <td class="px-5 py-2"><x-nivel-stock :producto="$producto" /></td>
                                <td class="px-5 py-2 font-medium text-gray-900">
                                    <a href="{{ route('kardex.productos', ['producto_id' => $producto->id]) }}" class="hover:text-indigo-700">{{ $producto->nombre }}</a>
                                </td>
                                <td class="px-5 py-2 text-gray-600">{{ $producto->categoria?->nombre ?? '—' }}</td>
                                <td class="px-5 py-2 text-right font-semibold text-red-600">{{ number_format($producto->stock_actual, 0, ',', '.') }} {{ $producto->unidad_medida }}</td>
                                <td class="px-5 py-2 text-right text-gray-600">{{ number_format($producto->stock_minimo, 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-6 text-center text-green-700">Todo el stock está sobre el mínimo.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
                @if ($totalAlertas > $bajoStock->count())
                    <div class="border-t border-gray-100 px-5 py-3 text-xs text-gray-500">
                        Mostrando {{ $bajoStock->count() }} de {{ $totalAlertas }}. <a href="{{ route('alertas.stock') }}" class="text-indigo-600 hover:text-indigo-900">Ver todos</a>
                    </div>
                @endif
            </div>

        </div>
    </div>
</x-app-layout>
