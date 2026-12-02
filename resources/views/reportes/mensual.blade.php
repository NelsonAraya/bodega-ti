@php
    $n = fn ($v) => number_format((int) round($v), 0, ',', '.');
    $t = $informe->totales;
    $a = $informe->anterior;
    $variacion = fn ($actual, $anterior) => $anterior > 0
        ? (($actual >= $anterior ? '+' : '−').number_format(abs(($actual - $anterior) / $anterior * 100), 0, ',', '.').'% vs mes anterior')
        : 'Mes anterior: '.number_format($anterior, 0, ',', '.');
    $st = $informe->stockTotales;
    $nombreMes = ucfirst($informe->mes->translatedFormat('F Y'));
    $mesParam = $informe->mes->format('Y-m');
@endphp
<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">Reportes · Informe mensual de consumo</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
            @include('reportes._pestanas')

            <form method="GET" class="flex flex-wrap items-end gap-2">
                <div>
                    <x-input-label value="Mes" class="text-xs" />
                    <x-select-input name="mes" onchange="this.form.submit()">
                        @foreach ($meses as $valor => $texto)
                            <option value="{{ $valor }}" @selected($mesParam === $valor)>{{ $texto }}</option>
                        @endforeach
                    </x-select-input>
                </div>
                <x-secondary-button type="submit">Ver</x-secondary-button>
                <div class="ms-auto flex flex-wrap gap-2">
                    <a href="{{ route('reportes.mensual', ['mes' => $mesParam, 'formato' => 'pdf']) }}" target="_blank">
                        <x-primary-button type="button">Ver / imprimir PDF</x-primary-button>
                    </a>
                    <a href="{{ route('reportes.mensual', ['mes' => $mesParam, 'formato' => 'pdf', 'descargar' => 1]) }}">
                        <x-secondary-button type="button">Descargar PDF</x-secondary-button>
                    </a>
                    <x-boton-excel />
                </div>
            </form>
            <x-input-error :messages="$errors->get('mes')" />

            <p class="text-sm text-gray-600">
                Informe de <strong>{{ $nombreMes }}</strong> ({{ $informe->inicio->format('d-m-Y') }} al {{ $informe->fin->format('d-m-Y') }}).
                Considera las actas de entrega del mes que no estaban anuladas al cierre del mes; las anulaciones se informan
                en el mes en que se hacen. Por eso el informe de un mes ya cerrado no cambia al generarlo de nuevo.
                El consumo y el stock consideran solo <strong>insumos</strong>; los equipos y otros artículos se informan en una sección aparte.
            </p>

            @if ($t->devuelto_meses_anteriores > 0)
                <div class="rounded-lg border border-yellow-200 bg-yellow-50 px-4 py-3 text-sm text-yellow-800">
                    En {{ $nombreMes }} se anularon actas de meses anteriores: se devolvieron <strong>{{ $n($t->devuelto_meses_anteriores) }}</strong> unidades.
                    Consumo neto del mes: <strong>{{ $n($t->consumo_neto) }}</strong> unidades.
                </div>
            @endif

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-stat-tile etiqueta="Actas de entrega vigentes" :valor="$n($t->actas)"
                             :nota="$variacion($t->actas, $a->actas).($informe->anuladas ? ' · '.$informe->anuladas.' anulada(s)' : '')" />
                <x-stat-tile etiqueta="Unidades entregadas" :valor="$n($t->unidades)" :nota="$variacion($t->unidades, $a->unidades)" />
                <x-stat-tile etiqueta="Centros de costo atendidos" :valor="$n($t->departamentos)" />
                <x-stat-tile etiqueta="Stock al cierre del mes" :valor="$n($st->cierre)"
                             :nota="$st->bajo_minimo || $st->agotados ? $n($st->bajo_minimo).' bajo mínimo · '.$n($st->agotados).' agotado(s)' : 'ningún producto bajo el mínimo'"
                             :class="$st->bajo_minimo || $st->agotados ? 'ring-1 ring-red-200' : ''" />
            </div>

            @if ($informe->departamentos->isEmpty())
                <div class="rounded-lg bg-white p-8 text-center text-sm text-gray-500 shadow-sm">No hubo entregas a centros de costo en {{ $nombreMes }}.</div>
            @else
                {{-- Consumo por departamento (Salud, Educación…) con sus centros de costo --}}
                <section class="rounded-lg bg-white shadow-sm">
                    <h3 class="border-b border-gray-100 px-5 py-4 font-semibold text-gray-800">Consumo por departamento</h3>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                <tr>
                                    <th class="px-5 py-2">Departamento / centro de costo</th>
                                    <th class="px-5 py-2 text-right">Actas</th>
                                    <th class="px-5 py-2 text-right">Unidades</th>
                                    <th class="px-5 py-2 text-right">% del total</th>
                                    <th class="w-1/4 px-5 py-2"></th>
                                </tr>
                            </thead>
                            @foreach ($informe->porDepartamento as $grupo)
                                @php($pct = $t->unidades ? $grupo->unidades / $t->unidades * 100 : 0)
                                <tbody class="border-t border-gray-200">
                                    <tr class="bg-indigo-50/50">
                                        <td class="px-5 py-2 font-semibold text-gray-800">{{ $grupo->departamento?->nombre ?? 'Sin departamento asignado' }}</td>
                                        <td class="px-5 py-2 text-right font-semibold">{{ $grupo->actas }}</td>
                                        <td class="px-5 py-2 text-right font-semibold">{{ $n($grupo->unidades) }}</td>
                                        <td class="px-5 py-2 text-right font-semibold">{{ number_format($pct, 1, ',', '.') }}%</td>
                                        <td class="px-5 py-2">
                                            <div class="h-2 rounded-full bg-gray-100"><div class="h-2 rounded-full bg-indigo-500" style="width: {{ $pct }}%"></div></div>
                                        </td>
                                    </tr>
                                    @foreach ($grupo->centros as $c)
                                        <tr class="border-t border-gray-100">
                                            <td class="py-1.5 pe-5 ps-10 text-gray-700"><a href="#depto-{{ $c->departamento->id }}" class="hover:text-indigo-700">{{ $c->departamento->nombre }}</a></td>
                                            <td class="px-5 py-1.5 text-right text-gray-600">{{ $c->actas->count() }}</td>
                                            <td class="px-5 py-1.5 text-right text-gray-700">{{ $n($c->unidades) }}</td>
                                            <td class="px-5 py-1.5 text-right text-gray-500">{{ $t->unidades ? number_format($c->unidades / $t->unidades * 100, 1, ',', '.') : 0 }}%</td>
                                            <td></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            @endforeach
                            <tfoot class="border-t border-gray-200 bg-gray-50 font-semibold">
                                <tr>
                                    <td class="px-5 py-2 text-right">Total</td>
                                    <td class="px-5 py-2 text-right">{{ $t->actas }}</td>
                                    <td class="px-5 py-2 text-right">{{ $n($t->unidades) }}</td>
                                    <td class="px-5 py-2 text-right">100%</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </section>

                {{-- Resumen por centro de costo --}}
                <section class="rounded-lg bg-white shadow-sm">
                    <h3 class="border-b border-gray-100 px-5 py-4 font-semibold text-gray-800">Resumen por centro de costo</h3>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                <tr>
                                    <th class="px-5 py-2">#</th>
                                    <th class="px-5 py-2">Centro de costo</th>
                                    <th class="px-5 py-2 text-right">Actas</th>
                                    <th class="px-5 py-2">N° de actas</th>
                                    <th class="px-5 py-2 text-right">Unidades</th>
                                    <th class="px-5 py-2 text-right">% del total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($informe->departamentos as $i => $d)
                                    <tr>
                                        <td class="px-5 py-2 text-gray-500">{{ $i + 1 }}</td>
                                        <td class="px-5 py-2"><a href="#depto-{{ $d->departamento->id }}" class="font-medium hover:text-indigo-700">{{ $d->departamento->nombre }}</a></td>
                                        <td class="px-5 py-2 text-right">{{ $d->actas->count() }}</td>
                                        <td class="px-5 py-2 font-mono text-xs">{{ $d->actas->pluck('folio')->join(', ') }}</td>
                                        <td class="px-5 py-2 text-right font-semibold">{{ $n($d->unidades) }}</td>
                                        <td class="px-5 py-2 text-right text-gray-500">{{ $t->unidades ? number_format($d->unidades / $t->unidades * 100, 1, ',', '.') : 0 }}%</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-gray-50 font-semibold">
                                <tr>
                                    <td colspan="2" class="px-5 py-2 text-right">Total</td>
                                    <td class="px-5 py-2 text-right">{{ $t->actas }}</td>
                                    <td></td>
                                    <td class="px-5 py-2 text-right">{{ $n($t->unidades) }}</td>
                                    <td class="px-5 py-2 text-right">100%</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </section>

                {{-- Detalle: qué se entregó a cada departamento --}}
                <h3 class="pt-2 text-lg font-semibold text-gray-800">Insumos entregados a cada centro de costo</h3>
                @foreach ($informe->departamentos as $d)
                    <section id="depto-{{ $d->departamento->id }}" class="scroll-mt-6 rounded-lg bg-white shadow-sm">
                        <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-gray-100 px-5 py-4">
                            <h4 class="font-semibold text-gray-800">{{ $d->departamento->nombre }}</h4>
                            <span class="text-sm text-gray-600">{{ $d->actas->count() }} acta(s) · {{ $n($d->unidades) }} unidades</span>
                        </div>
                        <div class="grid gap-6 p-5 lg:grid-cols-5">
                            <div class="overflow-x-auto lg:col-span-3">
                                <table class="min-w-full text-sm">
                                    <thead class="text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                        <tr>
                                            <th class="py-2 pe-3">Producto</th>
                                            <th class="py-2 pe-3 text-right">Cantidad</th>
                                            <th class="py-2">Entregado con acta(s)</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100">
                                        @foreach ($d->productos as $p)
                                            <tr>
                                                <td class="py-1.5 pe-3">{{ $p->producto->nombre }} <span class="font-mono text-xs text-gray-400">{{ $p->producto->codigo }}</span></td>
                                                <td class="whitespace-nowrap py-1.5 pe-3 text-right font-semibold">{{ $n($p->cantidad) }} <span class="text-xs font-normal text-gray-500">{{ $p->producto->unidad_medida }}</span></td>
                                                <td class="py-1.5 font-mono text-xs">{{ implode(', ', $p->folios) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <div class="lg:col-span-2">
                                <div class="mb-2 text-xs font-medium uppercase tracking-wider text-gray-500">Actas de entrega</div>
                                <ul class="space-y-1 text-sm">
                                    @foreach ($d->actas as $acta)
                                        <li>
                                            <a href="{{ route('salidas.show', $acta) }}" class="font-mono text-xs text-indigo-600 hover:text-indigo-900">{{ $acta->folio }}</a>
                                            · {{ $acta->fecha->format('d-m-Y') }} · {{ $acta->recibido_por_nombre }}
                                            @if ($acta->estaAnulada() && $acta->anulada_at->gt($informe->fin))
                                                <span class="ms-1 text-xs text-yellow-700">(anulada el {{ $acta->anulada_at->format('d-m-Y') }}; se informa en ese mes)</span>
                                            @else
                                                <x-estado-acta :estado="$acta->estado" class="ms-1" />
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    </section>
                @endforeach
            @endif

            {{-- Solicitudes de insumos (estado al cierre del mes) --}}
            @include('reportes._solicitudes-mes')

            {{-- Movimiento de stock del mes (desde el kardex) --}}
            <section class="rounded-lg bg-white shadow-sm">
                <div class="border-b border-gray-100 px-5 py-4">
                    <h3 class="font-semibold text-gray-800">Movimiento de stock del mes</h3>
                    <p class="text-xs text-gray-500">Stock al inicio + ingresos − entregas = stock al cierre del {{ $informe->fin->format('d-m-Y') }}. Ingresos y entregas consideran las anulaciones hechas en el mes.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-5 py-2">Producto</th>
                                <th class="px-5 py-2 text-right">Stock inicio</th>
                                <th class="px-5 py-2 text-right">Ingresos</th>
                                <th class="px-5 py-2 text-right">Entregas</th>
                                <th class="px-5 py-2 text-right">Stock cierre</th>
                                <th class="px-5 py-2 text-right">Mínimo</th>
                                <th class="px-5 py-2">Estado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($informe->stock as $s)
                                <tr>
                                    <td class="px-5 py-2">
                                        <a href="{{ route('kardex.productos', ['producto_id' => $s->producto->id, 'desde' => $informe->inicio->toDateString(), 'hasta' => $informe->fin->toDateString()]) }}"
                                           class="hover:text-indigo-700">{{ $s->producto->nombre }}</a>
                                        <span class="font-mono text-xs text-gray-400">{{ $s->producto->codigo }}</span>
                                    </td>
                                    <td class="px-5 py-2 text-right">{{ $n($s->inicial) }}</td>
                                    <td class="px-5 py-2 text-right text-green-700">{{ $s->ingresos ? $n($s->ingresos) : '' }}</td>
                                    <td class="px-5 py-2 text-right text-blue-700">{{ $s->entregas ? $n($s->entregas) : '' }}</td>
                                    <td class="px-5 py-2 text-right font-semibold">{{ $n($s->cierre) }} <span class="text-xs font-normal text-gray-500">{{ $s->producto->unidad_medida }}</span></td>
                                    <td class="px-5 py-2 text-right text-gray-500">{{ $n($s->producto->stock_minimo) }}</td>
                                    <td class="px-5 py-2">
                                        @if ($s->estado === 'agotado')
                                            <span class="inline-flex rounded-full bg-red-50 px-2.5 py-0.5 text-xs font-medium text-red-700 ring-1 ring-inset ring-red-200">Agotado</span>
                                        @elseif ($s->estado === 'bajo_minimo')
                                            <span class="inline-flex rounded-full bg-yellow-50 px-2.5 py-0.5 text-xs font-medium text-yellow-700 ring-1 ring-inset ring-yellow-200">Bajo mínimo</span>
                                        @else
                                            <span class="inline-flex rounded-full bg-green-50 px-2.5 py-0.5 text-xs font-medium text-green-700 ring-1 ring-inset ring-green-200">OK</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-5 py-6 text-center text-gray-500">No hay productos registrados.</td></tr>
                            @endforelse
                        </tbody>
                        <tfoot class="bg-gray-50 font-semibold">
                            <tr>
                                <td class="px-5 py-2 text-right">Total</td>
                                <td class="px-5 py-2 text-right">{{ $n($st->inicial) }}</td>
                                <td class="px-5 py-2 text-right">{{ $n($st->ingresos) }}</td>
                                <td class="px-5 py-2 text-right">{{ $n($st->entregas) }}</td>
                                <td class="px-5 py-2 text-right">{{ $n($st->cierre) }}</td>
                                <td colspan="2"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>

            {{-- Equipos y otros artículos: aparte, no se suman al consumo de insumos --}}
            @php($eq = $informe->equipos)
            @if ($eq->hay)
                <section class="rounded-lg border border-yellow-200 bg-white shadow-sm">
                    <div class="border-b border-yellow-100 px-5 py-4">
                        <h3 class="font-semibold text-gray-800">Equipos y otros artículos</h3>
                        <p class="text-xs text-gray-500">Artículos de tipos que no cuentan como insumo (computadores, impresoras, celulares, etc.). Se informan aparte y no se suman al consumo ni al stock de insumos.</p>
                        @if ($eq->porTipo->isNotEmpty())
                            <div class="mt-3 flex flex-wrap gap-2">
                                @foreach ($eq->porTipo as $g)
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-yellow-50 px-3 py-1 text-xs text-yellow-800 ring-1 ring-inset ring-yellow-200">
                                        {{ $g->tipo }} <strong>{{ $n($g->unidades) }}</strong>
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    @if ($eq->centros->isEmpty())
                        <p class="px-5 py-4 text-sm text-gray-500">No se entregaron equipos ni otros artículos en {{ $nombreMes }}.</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                    <tr>
                                        <th class="px-5 py-2">Centro de costo / artículo</th>
                                        <th class="px-5 py-2 text-right">Cantidad</th>
                                        <th class="px-5 py-2">Entregado con acta(s)</th>
                                    </tr>
                                </thead>
                                @foreach ($eq->centros as $c)
                                    <tbody class="border-t border-gray-200">
                                        <tr class="bg-indigo-50/50">
                                            <td class="px-5 py-2 font-semibold text-gray-800">{{ $c->departamento->nombre }} <span class="font-normal text-gray-500">· {{ $c->departamento->area?->nombre ?? 'sin departamento' }}</span></td>
                                            <td class="px-5 py-2 text-right font-semibold">{{ $n($c->unidades) }}</td>
                                            <td></td>
                                        </tr>
                                        @foreach ($c->productos as $p)
                                            <tr class="border-t border-gray-100">
                                                <td class="py-1.5 pe-5 ps-10 text-gray-700">{{ $p->producto->nombre }} <span class="font-mono text-xs text-gray-400">{{ $p->producto->codigo }}</span>
                                                    <span class="text-xs text-gray-500">· {{ $p->producto->categoria?->tipoCategoria?->nombre }}</span></td>
                                                <td class="whitespace-nowrap px-5 py-1.5 text-right">{{ $n($p->cantidad) }} <span class="text-xs text-gray-500">{{ $p->producto->unidad_medida }}</span></td>
                                                <td class="px-5 py-1.5 font-mono text-xs">{{ implode(', ', $p->folios) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                @endforeach
                                <tfoot class="border-t border-gray-200 bg-gray-50 font-semibold">
                                    <tr>
                                        <td class="px-5 py-2 text-right">Total ({{ $eq->totales->actas }} acta(s))</td>
                                        <td class="px-5 py-2 text-right">{{ $n($eq->totales->unidades) }}</td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    @endif

                    @if ($eq->stock->isNotEmpty())
                        <div class="border-t border-gray-100 px-5 pb-2 pt-4 text-xs font-medium uppercase tracking-wider text-gray-500">Movimiento de stock de equipos y otros</div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 text-sm">
                                <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                    <tr>
                                        <th class="px-5 py-2">Artículo</th>
                                        <th class="px-5 py-2 text-right">Stock inicio</th>
                                        <th class="px-5 py-2 text-right">Ingresos</th>
                                        <th class="px-5 py-2 text-right">Entregas</th>
                                        <th class="px-5 py-2 text-right">Stock cierre</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach ($eq->stock as $s)
                                        <tr>
                                            <td class="px-5 py-2">
                                                <a href="{{ route('kardex.productos', ['producto_id' => $s->producto->id, 'desde' => $informe->inicio->toDateString(), 'hasta' => $informe->fin->toDateString()]) }}"
                                                   class="hover:text-indigo-700">{{ $s->producto->nombre }}</a>
                                                <span class="font-mono text-xs text-gray-400">{{ $s->producto->codigo }}</span>
                                            </td>
                                            <td class="px-5 py-2 text-right">{{ $n($s->inicial) }}</td>
                                            <td class="px-5 py-2 text-right text-green-700">{{ $s->ingresos ? $n($s->ingresos) : '' }}</td>
                                            <td class="px-5 py-2 text-right text-blue-700">{{ $s->entregas ? $n($s->entregas) : '' }}</td>
                                            <td class="px-5 py-2 text-right font-semibold">{{ $n($s->cierre) }} <span class="text-xs font-normal text-gray-500">{{ $s->producto->unidad_medida }}</span></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            @endif

            {{-- Actas anuladas en el mes (por fecha de anulación) --}}
            <section class="rounded-lg border border-red-200 bg-white shadow-sm">
                <div class="border-b border-red-100 px-5 py-4">
                    <h3 class="font-semibold text-red-800">Actas anuladas en el mes ({{ $informe->anuladas }})</h3>
                    <p class="text-xs text-gray-500">Se informan para dejar constancia; el stock se revirtió al anularlas. Un acta de este mes anulada no suma en los totales; una de un mes anterior se descuenta del consumo de este mes.</p>
                </div>
                @if ($informe->actasAnuladas->isEmpty())
                    <p class="px-5 py-4 text-sm text-gray-500">No se anularon actas de entrega en {{ $nombreMes }}.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                <tr>
                                    <th class="px-5 py-2">Acta</th>
                                    <th class="px-5 py-2">Fecha</th>
                                    <th class="px-5 py-2">Centro de costo / recibió</th>
                                    <th class="px-5 py-2">Insumos del acta</th>
                                    <th class="px-5 py-2">Anulación</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($informe->actasAnuladas as $acta)
                                    <tr class="align-top">
                                        <td class="whitespace-nowrap px-5 py-2">
                                            <a href="{{ route('salidas.show', $acta) }}" class="font-mono text-xs text-indigo-600 hover:text-indigo-900">{{ $acta->folio }}</a>
                                            <x-estado-acta :estado="$acta->estado" class="ms-1" />
                                        </td>
                                        <td class="whitespace-nowrap px-5 py-2">
                                            {{ $acta->fecha->format('d-m-Y') }}
                                            @if ($acta->de_mes_anterior)
                                                <div class="text-xs text-yellow-700">Mes anterior: se descuenta</div>
                                            @endif
                                        </td>
                                        <td class="px-5 py-2">{{ $acta->departamento->nombre }}<div class="text-xs text-gray-500">{{ $acta->recibido_por_nombre }}</div></td>
                                        <td class="px-5 py-2">
                                            @foreach ($acta->detalles as $d)
                                                <div>{{ $d->producto->nombre }} × {{ $n($d->cantidad) }}</div>
                                            @endforeach
                                        </td>
                                        <td class="px-5 py-2 text-xs">
                                            {{ $acta->anulada_at?->format('d-m-Y H:i') }} · {{ $acta->anuladaPor?->name ?? '—' }}
                                            <div class="mt-0.5 text-gray-600">Motivo: {{ $acta->motivo_anulacion }}</div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
