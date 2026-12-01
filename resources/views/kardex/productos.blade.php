@php($n = fn ($v) => number_format((int) $v, 0, ',', '.'))
<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">
            Kardex @if ($producto) · {{ $producto->nombre }} @endif
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
            @include('kardex._pestanas')

            <form method="GET" class="flex flex-wrap items-end gap-2">
                <div>
                    <x-input-label value="Producto" class="text-xs" />
                    <x-buscador-select name="producto_id" class="w-full sm:w-80" :valor="$producto?->id"
                                       @elegido="$el.closest('form').submit()"
                                       buscar-placeholder="Nombre, código o categoría..."
                                       :opciones="collect([['id' => '', 'texto' => '— Todos los productos —']])->concat($selectorProductos->map(fn ($p) => [
                                           'id' => $p->id,
                                           'texto' => $p->nombre.($p->activo ? '' : ' (inactivo)'),
                                           'detalle' => collect([$p->codigo, $p->categoria?->nombre ?? 'Sin categoría'])->filter()->join(' · '),
                                           'claves' => $p->codigo,
                                       ]))->values()" />
                </div>

                @if ($producto)
                    <div>
                        <x-input-label value="Tipo" class="text-xs" />
                        <x-select-input name="tipo">
                            <option value="">Todos</option>
                            @foreach (\App\Models\Movimiento::TIPOS as $valor => $texto)
                                <option value="{{ $valor }}" @selected(request('tipo') === $valor)>{{ $texto }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                    <div>
                        <x-input-label value="Solicitud" class="text-xs" />
                        <x-text-input name="solicitud" value="{{ request('solicitud') }}" placeholder="SO-…" class="w-full sm:w-36" />
                    </div>
                @else
                    <div>
                        <x-input-label value="Buscar" class="text-xs" />
                        <x-text-input name="q" value="{{ request('q') }}" placeholder="Código o nombre..." class="w-full sm:w-48" />
                    </div>
                    <div>
                        <x-input-label value="Categoría" class="text-xs" />
                        <x-select-input name="categoria_id">
                            <option value="">Todas</option>
                            @foreach ($categorias as $categoria)
                                <option value="{{ $categoria->id }}" @selected(request('categoria_id') == $categoria->id)>{{ $categoria->nombre }}</option>
                            @endforeach
                        </x-select-input>
                    </div>
                @endif

                @include('kardex._fechas')
                <x-secondary-button type="submit">Filtrar</x-secondary-button>
                @if (request()->hasAny(['desde', 'hasta', 'tipo', 'q', 'categoria_id', 'solicitud']))
                    <a href="{{ route('kardex.productos', $producto ? ['producto_id' => $producto->id] : []) }}" class="px-2 py-2 text-sm text-gray-500 hover:text-gray-700">Limpiar filtros</a>
                @endif
                <x-boton-excel class="ms-auto" />
            </form>
            <x-input-error :messages="$errors->get('hasta')" />

            @if (! $producto)
                {{-- Listado de productos --}}
                <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Código</th>
                                <th class="px-4 py-3">Producto</th>
                                <th class="px-4 py-3">Categoría</th>
                                <th class="px-4 py-3 text-right">Stock actual</th>
                                <th class="px-4 py-3 text-right">Stock mínimo</th>
                                <th class="px-4 py-3 text-right">Movimientos{{ request('desde') || request('hasta') ? ' (período)' : '' }}</th>
                                <th class="px-4 py-3">Último movimiento</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($productos as $p)
                                <tr class="hover:bg-gray-50">
                                    <td class="whitespace-nowrap px-4 py-3 font-mono text-xs">{{ $p->codigo }}</td>
                                    <td class="px-4 py-3">
                                        {{ $p->nombre }}
                                        @unless ($p->activo)<span class="ms-1 text-xs text-gray-400">(inactivo)</span>@endunless
                                    </td>
                                    <td class="px-4 py-3">{{ $p->categoria?->nombre ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right font-semibold {{ $p->bajo_stock ? 'text-red-600' : '' }}">{{ $n($p->stock_actual) }}</td>
                                    <td class="px-4 py-3 text-right text-gray-500">{{ $n($p->stock_minimo) }}</td>
                                    <td class="px-4 py-3 text-right">{{ $n($p->movimientos_count) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">{{ $p->ultimo_movimiento ? \Illuminate\Support\Carbon::parse($p->ultimo_movimiento)->format('d-m-Y H:i') : '—' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <a href="{{ route('kardex.productos', ['producto_id' => $p->id] + request()->only('desde', 'hasta')) }}" class="text-indigo-600 hover:text-indigo-900">Ver kardex</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="px-4 py-8 text-center text-gray-500">No hay productos que coincidan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div>{{ $productos->links() }}</div>
            @else
                {{-- Kardex de un producto --}}
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <div class="bg-white p-4 shadow-sm sm:rounded-lg">
                        <div class="text-xs font-medium uppercase text-gray-500">Stock actual</div>
                        <div class="mt-1 text-2xl font-semibold {{ $producto->bajo_stock ? 'text-red-600' : 'text-gray-900' }}">{{ $n($producto->stock_actual) }}</div>
                        <div class="text-xs text-gray-500">{{ $producto->unidad_medida }} · mínimo {{ $n($producto->stock_minimo) }}</div>
                    </div>
                    <div class="bg-white p-4 shadow-sm sm:rounded-lg">
                        <div class="text-xs font-medium uppercase text-gray-500">Saldo inicial</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $saldoInicial !== null ? $n($saldoInicial) : '—' }}</div>
                        <div class="text-xs text-gray-500">antes del primer movimiento listado</div>
                    </div>
                    <div class="bg-white p-4 shadow-sm sm:rounded-lg">
                        <div class="text-xs font-medium uppercase text-gray-500">Ingresos</div>
                        <div class="mt-1 text-2xl font-semibold text-green-700">{{ $n($totales->ingresos) }}</div>
                        <div class="text-xs text-gray-500">
                            entradas vigentes
                            @if ($totales->ingresos_anulados > 0)
                                <span class="text-red-700">· se descontaron {{ $n($totales->ingresos_anulados) }} anuladas</span>
                            @endif
                        </div>
                    </div>
                    <div class="bg-white p-4 shadow-sm sm:rounded-lg">
                        <div class="text-xs font-medium uppercase text-gray-500">Egresos</div>
                        <div class="mt-1 text-2xl font-semibold text-blue-700">{{ $n($totales->egresos) }}</div>
                        <div class="text-xs text-gray-500">
                            salidas vigentes
                            @if ($totales->egresos_anulados > 0)
                                <span class="text-red-700">· se descontaron {{ $n($totales->egresos_anulados) }} devueltas por anulación</span>
                            @endif
                        </div>
                    </div>
                    <div class="bg-white p-4 shadow-sm sm:rounded-lg">
                        <div class="text-xs font-medium uppercase text-gray-500">Saldo final</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $saldoFinal !== null ? $n($saldoFinal) : '—' }}</div>
                        <div class="text-xs text-gray-500">{{ $n($totales->movimientos) }} movimiento(s)</div>
                    </div>
                </div>

                <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Fecha</th>
                                <th class="px-4 py-3">Tipo</th>
                                <th class="px-4 py-3">Acta</th>
                                <th class="px-4 py-3">Centro de costo / detalle</th>
                                <th class="px-4 py-3 text-right">Ingreso</th>
                                <th class="px-4 py-3 text-right">Egreso</th>
                                <th class="px-4 py-3 text-right">Saldo</th>
                                <th class="px-4 py-3">Usuario</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($movimientos as $m)
                                <tr class="hover:bg-gray-50 {{ $m->tipo === 'anulacion' ? 'bg-red-50/40' : '' }}">
                                    <td class="whitespace-nowrap px-4 py-2">{{ $m->fecha->format('d-m-Y H:i') }}</td>
                                    <td class="px-4 py-2"><x-tipo-movimiento :tipo="$m->tipo" /></td>
                                    <td class="whitespace-nowrap px-4 py-2 font-mono text-xs">
                                        @if ($m->url_documento)
                                            <a href="{{ $m->url_documento }}" class="text-indigo-600 hover:text-indigo-900">{{ $m->documento->folio }}</a>
                                        @else
                                            —
                                        @endif
                                        @if ($m->folio_solicitud)
                                            <a href="{{ route('solicitudes.show', $m->documento->solicitud_id) }}" class="block text-gray-500 hover:text-indigo-700" title="Solicitud que despachó esta acta">{{ $m->folio_solicitud }}</a>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2">
                                        {{ $m->departamento?->nombre }}
                                        @if ($m->documento instanceof \App\Models\Entrada)
                                            {{ $m->documento->proveedor?->razon_social ?? $m->documento->entregado_por_nombre }}
                                        @endif
                                        @if ($m->tipo === 'anulacion')
                                            <div class="text-xs text-red-700">{{ $m->observacion }}</div>
                                        @endif
                                    </td>
                                    {{-- La anulación va en la columna del movimiento que anula, en negativo (lo descuenta) --}}
                                    @php([$ingreso, $egreso] = $m->columnasKardex())
                                    <td class="px-4 py-2 text-right {{ $ingreso < 0 ? 'text-red-700' : 'text-green-700' }}">{{ $ingreso === null ? '' : ($ingreso < 0 ? '−'.$n(-$ingreso) : $n($ingreso)) }}</td>
                                    <td class="px-4 py-2 text-right {{ $egreso < 0 ? 'text-red-700' : 'text-blue-700' }}">{{ $egreso === null ? '' : ($egreso < 0 ? '−'.$n(-$egreso) : $n($egreso)) }}</td>
                                    <td class="px-4 py-2 text-right font-semibold">{{ $n($m->stock_posterior) }}</td>
                                    <td class="px-4 py-2 text-gray-600">{{ $m->usuario?->name }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="px-4 py-8 text-center text-gray-500">Este producto no tiene movimientos{{ request()->hasAny(['desde', 'hasta', 'tipo']) ? ' con los filtros aplicados' : '' }}.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-gray-500">Los movimientos se listan en el orden en que se registraron; la columna "Saldo" es el stock que quedó después de cada uno.</p>
                <div>{{ $movimientos->links() }}</div>

                <a href="{{ route('kardex.productos') }}" class="inline-block text-sm text-indigo-600 hover:text-indigo-900">&larr; Volver al listado de productos</a>
            @endif
        </div>
    </div>
</x-app-layout>
