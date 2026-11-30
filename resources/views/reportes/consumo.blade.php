@php
    $n = fn ($v) => number_format((int) round($v), 0, ',', '.');
    $pesos = fn ($v) => '$ '.number_format((float) $v, 0, ',', '.');
    $enPesos = $metrica === 'valor';
    $valorDe = fn ($fila) => $enPesos ? $fila->valor : $fila->unidades;
    $grafico = fn ($tipo, $filas, $etiqueta) => json_encode([
        'tipo' => $tipo,
        'etiquetas' => $filas->map($etiqueta)->values(),
        'valores' => $filas->map(fn ($f) => round($valorDe($f)))->values(),
        'formato' => $enPesos ? 'pesos' : 'unidades',
    ]);
@endphp
<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">Reportes · Consumo</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
            @include('reportes._pestanas')

            {{-- Filtros (una fila sobre los gráficos) --}}
            <form method="GET" x-data="{ periodo: @js($periodo) }" class="flex flex-wrap items-end gap-2">
                <div>
                    <x-input-label value="Período" class="text-xs" />
                    <x-select-input name="periodo" x-model="periodo">
                        @foreach (\App\Http\Controllers\ReporteController::PERIODOS as $valor => $texto)
                            <option value="{{ $valor }}" @selected($periodo === $valor)>{{ $texto }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <div x-show="periodo === 'personalizado'" x-cloak class="flex flex-wrap gap-2">
                    <div>
                        <x-input-label value="Desde" class="text-xs" />
                        <x-text-input type="date" name="desde" value="{{ request('desde', $desde->toDateString()) }}" x-bind:disabled="periodo !== 'personalizado'" />
                    </div>
                    <div>
                        <x-input-label value="Hasta" class="text-xs" />
                        <x-text-input type="date" name="hasta" value="{{ request('hasta', $hasta->toDateString()) }}" x-bind:disabled="periodo !== 'personalizado'" />
                    </div>
                </div>
                <div>
                    <x-input-label value="Categoría" class="text-xs" />
                    <x-select-input name="categoria_id">
                        <option value="">Todas</option>
                        @foreach ($categorias as $c)
                            <option value="{{ $c->id }}" @selected(request('categoria_id') == $c->id)>{{ $c->nombre }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <div>
                    <x-input-label value="Producto" class="text-xs" />
                    <x-select-input name="producto_id" class="w-full sm:w-56">
                        <option value="">Todos</option>
                        @foreach ($listaProductos as $p)
                            <option value="{{ $p->id }}" @selected(request('producto_id') == $p->id)>{{ $p->nombre }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <div>
                    <x-input-label value="Centro de costo" class="text-xs" />
                    <x-select-input name="departamento_id" class="w-full sm:w-48">
                        <option value="">Todos</option>
                        @foreach ($listaDepartamentos as $d)
                            <option value="{{ $d->id }}" @selected(request('departamento_id') == $d->id)>{{ $d->nombre }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <div>
                    <x-input-label value="Medir en" class="text-xs" />
                    <x-select-input name="metrica">
                        <option value="unidades" @selected(! $enPesos)>Unidades</option>
                        <option value="valor" @selected($enPesos)>Pesos ($)</option>
                    </x-select-input>
                </div>
                <x-secondary-button type="submit">Aplicar</x-secondary-button>
                <x-boton-excel class="ms-auto" />
            </form>
            @if ($errors->any())
                <div class="text-sm text-red-600">{{ $errors->first() }}</div>
            @endif

            <p class="text-sm text-gray-600">
                Período: <strong>{{ $desde->format('d-m-Y') }}</strong> al <strong>{{ $hasta->format('d-m-Y') }}</strong>.
                El consumo descuenta las actas de entrega anuladas.
            </p>

            {{-- Indicadores --}}
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-stat-tile etiqueta="Unidades entregadas" :valor="$n($totales->unidades)" nota="suma de todos los insumos" />
                <x-stat-tile etiqueta="Valor estimado" :valor="$pesos($totales->valor)"
                             :nota="$totales->unidades_sin_precio ? $n($totales->unidades_sin_precio).' unid. sin precio de referencia' : 'según precio de referencia'" />
                <x-stat-tile etiqueta="Actas de entrega" :valor="$n($totales->actas)" nota="no incluye anuladas" />
                <x-stat-tile etiqueta="Centros de costo atendidos" :valor="$n($totales->departamentos)" />
            </div>

            @if ($totales->unidades === 0 && $departamentos->isEmpty())
                <div class="rounded-lg bg-white p-8 text-center text-sm text-gray-500 shadow-sm">No hay entregas en el período y filtros seleccionados.</div>
            @else
                {{-- Ranking de departamentos --}}
                <section class="rounded-lg bg-white shadow-sm">
                    <div class="border-b border-gray-100 px-5 py-4">
                        <h3 class="font-semibold text-gray-800">Consumo por centro de costo</h3>
                        <p class="text-xs text-gray-500">{{ $enPesos ? 'Valor estimado en pesos' : 'Unidades entregadas' }}, de mayor a menor</p>
                    </div>
                    <div class="grid gap-6 p-5 lg:grid-cols-5">
                        <div class="lg:col-span-3" style="height: {{ max(160, $departamentos->count() * 36 + 40) }}px">
                            <canvas role="img" aria-label="Gráfico de barras: consumo por centro de costo"
                                    data-grafico="{{ $grafico('barras-h', $departamentos, fn ($f) => $f->nombre) }}"></canvas>
                        </div>
                        <div class="overflow-x-auto lg:col-span-2">
                            <table class="min-w-full text-sm">
                                <thead class="text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                    <tr>
                                        <th class="py-2 pe-2">#</th>
                                        <th class="py-2 pe-2">Centro de costo</th>
                                        <th class="py-2 pe-2 text-right">Unidades</th>
                                        <th class="py-2 pe-2 text-right">Valor</th>
                                        <th class="py-2 text-right">%</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @php($totalMetrica = $enPesos ? $totales->valor : $totales->unidades)
                                    @foreach ($departamentos as $i => $f)
                                        <tr>
                                            <td class="py-1.5 pe-2 text-gray-500">{{ $i + 1 }}</td>
                                            <td class="py-1.5 pe-2">
                                                <a href="{{ route('kardex.departamentos', ['departamento_id' => $f->id, 'desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString()]) }}" class="hover:text-indigo-700">{{ $f->nombre }}</a>
                                            </td>
                                            <td class="py-1.5 pe-2 text-right">{{ $n($f->unidades) }}</td>
                                            <td class="py-1.5 pe-2 text-right">{{ $pesos($f->valor) }}</td>
                                            <td class="py-1.5 text-right text-gray-500">{{ $totalMetrica > 0 ? number_format($valorDe($f) / $totalMetrica * 100, 1, ',', '.') : '0' }}%</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                {{-- Consumo mensual --}}
                <section class="rounded-lg bg-white shadow-sm" x-data="{ tabla: false }">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-5 py-4">
                        <div>
                            <h3 class="font-semibold text-gray-800">Consumo en el tiempo</h3>
                            <p class="text-xs text-gray-500">{{ $enPesos ? 'Valor estimado' : 'Unidades entregadas' }} por mes</p>
                        </div>
                        <button type="button" @click="tabla = ! tabla" class="text-sm text-indigo-600 hover:text-indigo-900" x-text="tabla ? 'Ver gráfico' : 'Ver tabla'"></button>
                    </div>
                    <div class="p-5">
                        <div x-show="! tabla" style="height: 280px">
                            <canvas role="img" aria-label="Gráfico de columnas: consumo por mes"
                                    data-grafico="{{ $grafico('barras', $meses, fn ($f) => $f->etiqueta) }}"></canvas>
                        </div>
                        <div x-show="tabla" x-cloak class="overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead class="text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                    <tr>
                                        <th class="py-2 pe-4">Mes</th>
                                        <th class="py-2 pe-4 text-right">Actas</th>
                                        <th class="py-2 pe-4 text-right">Unidades</th>
                                        <th class="py-2 text-right">Valor</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach ($meses as $f)
                                        <tr>
                                            <td class="py-1.5 pe-4">{{ $f->etiqueta }}</td>
                                            <td class="py-1.5 pe-4 text-right">{{ $n($f->actas) }}</td>
                                            <td class="py-1.5 pe-4 text-right">{{ $n($f->unidades) }}</td>
                                            <td class="py-1.5 text-right">{{ $pesos($f->valor) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot class="font-semibold">
                                    <tr>
                                        <td class="py-2 pe-4">Promedio mensual</td>
                                        <td></td>
                                        <td class="py-2 pe-4 text-right">{{ $n($meses->avg('unidades')) }}</td>
                                        <td class="py-2 text-right">{{ $pesos($meses->avg('valor')) }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        <p class="mt-3 text-xs text-gray-500">
                            Promedio mensual: <strong>{{ $enPesos ? $pesos($meses->avg('valor')) : $n($meses->avg('unidades')).' unidades' }}</strong>
                            @php($pico = $meses->sortByDesc($enPesos ? 'valor' : 'unidades')->first())
                            @if ($pico && $valorDe($pico) > 0)
                                · Mes de mayor consumo: <strong>{{ $pico->etiqueta }}</strong> ({{ $enPesos ? $pesos($pico->valor) : $n($pico->unidades).' unidades' }})
                            @endif
                        </p>
                    </div>
                </section>

                {{-- Productos más consumidos --}}
                <section class="rounded-lg bg-white shadow-sm">
                    <div class="border-b border-gray-100 px-5 py-4">
                        <h3 class="font-semibold text-gray-800">Productos más consumidos</h3>
                        <p class="text-xs text-gray-500">Top {{ $productos->count() }} · {{ $enPesos ? 'valor estimado' : 'unidades entregadas' }}</p>
                    </div>
                    <div class="grid gap-6 p-5 lg:grid-cols-5">
                        <div class="lg:col-span-3" style="height: {{ max(160, $productos->count() * 36 + 40) }}px">
                            <canvas role="img" aria-label="Gráfico de barras: productos más consumidos"
                                    data-grafico="{{ $grafico('barras-h', $productos, fn ($f) => \Illuminate\Support\Str::limit($f->nombre, 38)) }}"></canvas>
                        </div>
                        <div class="overflow-x-auto lg:col-span-2">
                            <table class="min-w-full text-sm">
                                <thead class="text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                    <tr>
                                        <th class="py-2 pe-2">#</th>
                                        <th class="py-2 pe-2">Producto</th>
                                        <th class="py-2 pe-2 text-right">Cantidad</th>
                                        <th class="py-2 text-right">Valor</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach ($productos as $i => $f)
                                        <tr>
                                            <td class="py-1.5 pe-2 text-gray-500">{{ $i + 1 }}</td>
                                            <td class="py-1.5 pe-2">
                                                <a href="{{ route('kardex.productos', ['producto_id' => $f->id, 'desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString()]) }}" class="hover:text-indigo-700">{{ $f->nombre }}</a>
                                            </td>
                                            <td class="whitespace-nowrap py-1.5 pe-2 text-right">{{ $n($f->unidades) }} <span class="text-xs text-gray-500">{{ $f->unidad_medida }}</span></td>
                                            <td class="py-1.5 text-right">{{ $pesos($f->valor) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
            @endif
        </div>
    </div>
</x-app-layout>
