@php($n = fn ($v) => number_format((int) $v, 0, ',', '.'))
<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">
            Kardex @if ($departamento) · {{ $departamento->nombre }} @endif
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
            @include('kardex._pestanas')

            <form method="GET" class="flex flex-wrap items-end gap-2">
                <div>
                    <x-input-label value="Centro de costo" class="text-xs" />
                    <x-buscador-select name="departamento_id" class="w-full sm:w-80" :valor="$departamento?->id"
                                       @elegido="$el.closest('form').submit()"
                                       buscar-placeholder="Buscar por nombre, sigla o departamento..."
                                       :opciones="collect([['id' => '', 'texto' => '— Todos los centros de costo —']])->concat($selectorDepartamentos->map(fn ($d) => [
                                           'id' => $d->id,
                                           'texto' => $d->nombre.($d->activo ? '' : ' (inactivo)'),
                                           'detalle' => collect([$d->sigla, $d->area?->nombre])->filter()->join(' · '),
                                       ]))->values()" />
                </div>
                <div>
                    <x-input-label value="Producto" class="text-xs" />
                    <x-buscador-select name="producto_id" class="w-full sm:w-72" :valor="request('producto_id')"
                                       buscar-placeholder="Nombre, código o categoría..."
                                       :opciones="collect([['id' => '', 'texto' => 'Todos']])->concat($selectorProductos->map(fn ($p) => [
                                           'id' => $p->id,
                                           'texto' => $p->nombre.($p->activo ? '' : ' (inactivo)'),
                                           'detalle' => collect([$p->codigo, $p->categoria?->nombre])->filter()->join(' · '),
                                           'claves' => $p->codigo,
                                       ]))->values()" />
                </div>
                <div>
                    <x-input-label value="Solicitud" class="text-xs" />
                    <x-text-input name="solicitud" value="{{ request('solicitud') }}" placeholder="SO-…" class="w-full sm:w-36" />
                </div>
                @include('kardex._fechas')
                <x-secondary-button type="submit">Filtrar</x-secondary-button>
                @if (request()->hasAny(['desde', 'hasta', 'producto_id', 'solicitud']))
                    <a href="{{ route('kardex.departamentos', $departamento ? ['departamento_id' => $departamento->id] : []) }}" class="px-2 py-2 text-sm text-gray-500 hover:text-gray-700">Limpiar filtros</a>
                @endif
                <x-boton-excel class="ms-auto" />
            </form>
            <x-input-error :messages="$errors->get('hasta')" />

            @if (! $departamento)
                {{-- Resumen por departamento --}}
                <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Centro de costo</th>
                                <th class="px-4 py-3">Departamento</th>
                                <th class="px-4 py-3 text-right">Actas de entrega</th>
                                <th class="px-4 py-3 text-right">Unidades entregadas</th>
                                <th class="px-4 py-3 text-right">Devueltas (anulación)</th>
                                <th class="px-4 py-3 text-right">Total neto</th>
                                <th class="px-4 py-3">Última entrega</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($filas as $fila)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3">
                                        {{ $fila->departamento->nombre }}
                                        @unless ($fila->departamento->activo)<span class="ms-1 text-xs text-gray-400">(inactivo)</span>@endunless
                                    </td>
                                    <td class="px-4 py-3 text-gray-600">{{ $fila->departamento->area?->nombre ?: '—' }}</td>
                                    <td class="px-4 py-3 text-right">{{ $n($fila->actas) }}</td>
                                    <td class="px-4 py-3 text-right">{{ $n($fila->entregado) }}</td>
                                    <td class="px-4 py-3 text-right text-red-700">{{ $fila->anulado ? '−'.$n($fila->anulado) : '' }}</td>
                                    <td class="px-4 py-3 text-right font-semibold">{{ $n($fila->neto) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3">{{ $fila->ultima_entrega ? \Illuminate\Support\Carbon::parse($fila->ultima_entrega)->format('d-m-Y H:i') : '—' }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <a href="{{ route('kardex.departamentos', ['departamento_id' => $fila->departamento->id] + request()->only('desde', 'hasta', 'producto_id')) }}" class="text-indigo-600 hover:text-indigo-900">Ver kardex</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="px-4 py-8 text-center text-gray-500">No hay centros de costo registrados.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-gray-500">Total neto = unidades entregadas menos las devueltas por actas anuladas. Ordenado de mayor a menor consumo.</p>
            @else
                {{-- Totales por producto del departamento --}}
                <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                    <h3 class="border-b border-gray-200 px-4 py-3 text-sm font-semibold text-gray-700">Total recibido por producto</h3>
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Código</th>
                                <th class="px-4 py-3">Producto</th>
                                <th class="px-4 py-3">Categoría</th>
                                <th class="px-4 py-3 text-right">Entregado</th>
                                <th class="px-4 py-3 text-right">Devuelto (anulación)</th>
                                <th class="px-4 py-3 text-right">Total neto</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($porProducto as $fila)
                                <tr class="hover:bg-gray-50">
                                    <td class="whitespace-nowrap px-4 py-2 font-mono text-xs">{{ $fila->producto->codigo }}</td>
                                    <td class="px-4 py-2">{{ $fila->producto->nombre }}</td>
                                    <td class="px-4 py-2 text-gray-600">{{ $fila->producto->categoria?->nombre ?? '—' }}</td>
                                    <td class="px-4 py-2 text-right">{{ $n($fila->entregado) }}</td>
                                    <td class="px-4 py-2 text-right text-red-700">{{ $fila->anulado ? '−'.$n($fila->anulado) : '' }}</td>
                                    <td class="px-4 py-2 text-right font-semibold">{{ $n($fila->neto) }} <span class="text-xs font-normal text-gray-500">{{ $fila->producto->unidad_medida }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">Este centro de costo no ha recibido insumos{{ request()->hasAny(['desde', 'hasta', 'producto_id']) ? ' con los filtros aplicados' : '' }}.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Detalle de movimientos --}}
                <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
                    <h3 class="border-b border-gray-200 px-4 py-3 text-sm font-semibold text-gray-700">Detalle de entregas</h3>
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Fecha</th>
                                <th class="px-4 py-3">Tipo</th>
                                <th class="px-4 py-3">Acta</th>
                                <th class="px-4 py-3">Producto</th>
                                <th class="px-4 py-3 text-right">Cantidad</th>
                                <th class="px-4 py-3">Recibió</th>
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
                                    <td class="px-4 py-2">{{ $m->producto->nombre }}</td>
                                    <td class="px-4 py-2 text-right font-semibold {{ $m->tipo === 'anulacion' ? 'text-red-700' : '' }}">
                                        {{ $m->tipo === 'anulacion' ? '−'.$n($m->cantidad) : $n(-$m->cantidad) }}
                                    </td>
                                    <td class="px-4 py-2">{{ $m->documento?->recibido_por_nombre ?? '—' }}</td>
                                    <td class="px-4 py-2 text-gray-600">{{ $m->usuario?->name }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-4 py-8 text-center text-gray-500">Sin movimientos.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div>{{ $movimientos->links() }}</div>

                <a href="{{ route('kardex.departamentos') }}" class="inline-block text-sm text-indigo-600 hover:text-indigo-900">&larr; Volver al resumen de centros de costo</a>
            @endif
        </div>
    </div>
</x-app-layout>
