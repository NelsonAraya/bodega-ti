@php
    // Al despachar una solicitud, el máximo por producto es lo que alcance entre el stock y el saldo por entregar
    $productosInfo = $categorias->flatMap->productos->mapWithKeys(fn ($p) => [
        $p->id => ['unidad' => $p->unidad_medida, 'stock' => $p->stock_actual,
            'saldo' => $saldos?->get($p->id), 'max' => min($p->stock_actual, $saldos?->get($p->id) ?? PHP_INT_MAX)],
    ]);
    // Buscador de productos (igual que en entradas): por nombre, código y categoría
    $opcionesProductos = $categorias->flatMap(fn ($c) => $c->productos->map(fn ($p) => [
        'id' => $p->id, 'texto' => $p->nombre, 'detalle' => $p->codigo.' · '.$c->nombre, 'claves' => $p->codigo,
    ]))->sortBy('texto', SORT_NATURAL | SORT_FLAG_CASE)->values();
    $receptoresJs = $receptores->map(fn ($r) => [
        'id' => $r->id,
        'nombre' => $r->nombre,
        'detalle' => collect([$r->rut_formateado, $r->cargo])->filter()->join(' · '),
        'departamento_id' => $r->departamento_id,
    ])->values();
    $itemsIniciales = old('items', [['producto_id' => '', 'cantidad' => 1]]);
    $departamentoInicial = old('departamento_id', $solicitud?->departamento_id ?? '');
    $receptorInicial = old('receptor_id', '');
    $nuevoInicial = (bool) old('nuevo_receptor');
    $propuesto = ['nombre' => '', 'rut' => '', 'cargo' => ''];

    if ($solicitud) {
        // Se propone entregar todo lo que alcance del saldo de cada producto
        if (! old('items')) {
            $itemsIniciales = $productosInfo->map(fn ($info, $id) => ['producto_id' => (string) $id, 'cantidad' => $info['max']])->values()->all()
                ?: [['producto_id' => '', 'cantidad' => 1]];
        }
        $sinStock = $solicitud->detalles->filter(fn ($d) => $d->saldo > 0 && ! $productosInfo->has($d->producto_id));

        // Quien recibe: se propone a quien pidió (si ya es receptor del centro de costo, se elige; si no, persona nueva)
        if (! old('_token')) {
            $receptor = $receptores->where('departamento_id', $solicitud->departamento_id)->first(fn ($r) =>
                ($solicitud->solicitante_rut && $r->rut === $solicitud->solicitante_rut)
                || mb_strtolower(trim($r->nombre)) === mb_strtolower(trim($solicitud->solicitante_nombre)));
            if ($receptor) {
                $receptorInicial = (string) $receptor->id;
            } else {
                $nuevoInicial = true;
                $propuesto = ['nombre' => $solicitud->solicitante_nombre, 'rut' => \App\Support\Rut::formatear($solicitud->solicitante_rut) ?? '',
                    'cargo' => $solicitud->solicitante_cargo ?? ''];
            }
        }
    }
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">
            @if ($solicitud)
                Despachar solicitud <span class="font-mono">{{ $solicitud->folio }}</span>
            @else
                Nueva salida a centro de costo
            @endif
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-5xl sm:px-6 lg:px-8">
            <x-flash />

            @if ($errors->any())
                <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    Revise los campos marcados.
                    @if ($errors->has('items')) {{ $errors->first('items') }} @endif
                </div>
            @endif

            @if ($solicitud)
                <div class="mb-4 rounded-md border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-900">
                    Entrega de la solicitud <a href="{{ route('solicitudes.show', $solicitud) }}" class="font-mono font-semibold underline">{{ $solicitud->folio }}</a>
                    de {{ $solicitud->solicitante_nombre }} ({{ $solicitud->departamento->nombre }}).
                    Puede entregar todo o una parte del saldo; lo que falte quedará pendiente en la solicitud.
                    @if ($sinStock->isNotEmpty())
                        <p class="mt-1 text-amber-800">Sin stock por ahora (quedan por entregar):
                            {{ $sinStock->map(fn ($d) => $d->producto->nombre.' ('.$d->saldo.')')->join(', ') }}.</p>
                    @endif
                </div>
            @endif

            @if ($categorias->isEmpty())
                <div class="mb-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    @if ($solicitud)
                        No hay stock de ninguno de los productos por entregar de esta solicitud. Despáchela cuando registre la entrada.
                    @else
                        No hay productos con stock disponible. Primero registre una <a href="{{ route('entradas.create') }}" class="underline">entrada a bodega</a>.
                    @endif
                </div>
            @endif

            <form method="POST" action="{{ route('salidas.store') }}"
                  x-data="salidaForm(@js($itemsIniciales), @js($productosInfo), @js($receptoresJs), @js($porEntregar))"
                  class="space-y-6">
                @csrf
                @if ($solicitud)
                    <input type="hidden" name="solicitud_id" value="{{ $solicitud->id }}">
                @endif

                {{-- Destino --}}
                <div class="space-y-6 bg-white p-6 shadow-sm sm:rounded-lg">
                    <h3 class="font-semibold text-gray-800">Datos de la entrega</h3>

                    <div class="grid gap-6 sm:grid-cols-3">
                        <div>
                            <x-input-label value="Fecha y hora de entrega" />
                            <x-fecha-automatica />
                        </div>
                        <div class="sm:col-span-2">
                            <x-input-label for="departamento_id" value="Centro de costo de destino *" />
                            @if ($solicitud)
                                <input type="hidden" name="departamento_id" value="{{ $solicitud->departamento_id }}">
                                <div class="mt-1 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-800">
                                    {{ $solicitud->departamento->nombre }}
                                    <span class="text-xs text-gray-500">{{ collect([$solicitud->departamento->sigla, $solicitud->departamento->area?->nombre])->filter()->join(' · ') }} · fijado por la solicitud</span>
                                </div>
                            @else
                            <x-buscador-select name="departamento_id" class="mt-1" x-model="departamentoId"
                                               :valor="old('departamento_id')" placeholder="— Seleccione el centro de costo —"
                                               buscar-placeholder="Buscar por nombre, sigla o departamento..."
                                               :opciones="$departamentos->map(fn ($d) => [
                                                   'id' => $d->id,
                                                   'texto' => $d->nombre,
                                                   'detalle' => collect([$d->sigla, $d->area?->nombre])->filter()->join(' · '),
                                               ])->values()" />
                            @endif
                            <x-input-error :messages="$errors->get('departamento_id')" class="mt-2" />
                            <template x-if="(porEntregar[departamentoId] || []).length">
                                <div class="mt-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                                    Este centro de costo tiene solicitudes aprobadas por entregar. Si esta entrega corresponde a una de ellas, despáchela desde la solicitud:
                                    <template x-for="s in porEntregar[departamentoId]" :key="s.folio">
                                        <a :href="s.url" class="ms-1 font-mono font-semibold underline" x-text="s.folio"></a>
                                    </template>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- Quién recibe --}}
                    <div class="rounded-md border border-gray-200 p-4">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-sm font-medium text-gray-700">¿Quién recibe? *</span>
                            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                                <input type="checkbox" name="nuevo_receptor" value="1" x-model="nuevoReceptor" class="rounded border-gray-300 text-indigo-600">
                                Es una persona nueva (registrarla)
                            </label>
                        </div>

                        <div x-show="!nuevoReceptor">
                            <select name="receptor_id" x-model="receptorId" :disabled="nuevoReceptor || !departamentoId"
                                    class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 disabled:bg-gray-100">
                                <option value="" x-text="departamentoId ? (receptoresDelDepto().length ? '— Seleccione —' : 'Sin personas registradas: marque «persona nueva»') : 'Primero seleccione el centro de costo'"></option>
                                <template x-for="r in receptoresDelDepto()" :key="r.id">
                                    <option :value="r.id" x-text="r.nombre + (r.detalle ? ' · ' + r.detalle : '')" :selected="r.id == receptorId"></option>
                                </template>
                            </select>
                            <x-input-error :messages="$errors->get('receptor_id')" class="mt-2" />
                        </div>

                        <div x-show="nuevoReceptor" x-cloak class="grid gap-4 sm:grid-cols-3">
                            <div>
                                <x-input-label for="nuevo_nombre" value="Nombre completo *" />
                                <x-text-input id="nuevo_nombre" name="nuevo_nombre" class="mt-1 block w-full" :value="old('nuevo_nombre', $propuesto['nombre'])" />
                                <x-input-error :messages="$errors->get('nuevo_nombre')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="nuevo_rut" value="RUT" />
                                <x-text-input id="nuevo_rut" name="nuevo_rut" class="mt-1 block w-full" :value="old('nuevo_rut', $propuesto['rut'])" placeholder="12.345.678-9" />
                                <x-input-error :messages="$errors->get('nuevo_rut')" class="mt-2" />
                            </div>
                            <div>
                                <x-input-label for="nuevo_cargo" value="Cargo" />
                                <x-text-input id="nuevo_cargo" name="nuevo_cargo" class="mt-1 block w-full" :value="old('nuevo_cargo', $propuesto['cargo'])" />
                                <x-input-error :messages="$errors->get('nuevo_cargo')" class="mt-2" />
                            </div>
                            <p class="text-xs text-gray-500 sm:col-span-3">Quedará guardada como receptor del centro de costo seleccionado.</p>
                        </div>
                    </div>

                    <div class="grid gap-6 sm:grid-cols-3">
                        <div @class(['hidden' => $solicitud])>
                            <x-input-label for="numero_solicitud" value="N° de solicitud / memo" />
                            <x-text-input id="numero_solicitud" name="numero_solicitud" class="mt-1 block w-full" :value="old('numero_solicitud')" placeholder="Opcional" />
                            <x-input-error :messages="$errors->get('numero_solicitud')" class="mt-2" />
                        </div>
                        <div class="sm:col-span-2">
                            <x-input-label for="motivo" value="Motivo" />
                            <x-text-input id="motivo" name="motivo" class="mt-1 block w-full" :value="old('motivo')" placeholder="Ej: Reposición mensual, impresora nueva, etc." />
                            <x-input-error :messages="$errors->get('motivo')" class="mt-2" />
                        </div>
                    </div>

                    <div class="rounded-md bg-gray-50 px-4 py-3 text-sm text-gray-700">
                        <span class="font-medium">Entrega (bodega):</span>
                        {{ auth()->user()->name }}
                        @if (auth()->user()->cargo) · {{ auth()->user()->cargo }} @endif
                        @unless (auth()->user()->rut)
                            <span class="ms-2 text-xs text-amber-700">(Complete su RUT y cargo en <a href="{{ route('profile.edit') }}" class="underline">Perfil</a> para que aparezcan en el acta)</span>
                        @endunless
                    </div>
                </div>

                {{-- Detalle --}}
                <div class="bg-white p-6 shadow-sm sm:rounded-lg">
                    <div class="mb-4 flex items-center justify-between">
                        <h3 class="font-semibold text-gray-800">Productos entregados</h3>
                        <x-secondary-button type="button" @click="agregar()">+ Agregar producto</x-secondary-button>
                    </div>

                    <div class="overflow-x-auto md:overflow-visible">
                        <table class="min-w-full text-sm">
                            <thead class="text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                <tr>
                                    <th class="py-2 pe-2">Producto *</th>
                                    <th class="w-32 px-2 py-2">Cantidad *</th>
                                    @if ($solicitud)<th class="w-28 px-2 py-2 text-right">Por entregar</th>@endif
                                    <th class="w-40 px-2 py-2 text-right">Stock disponible</th>
                                    <th class="w-10"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(item, i) in items" :key="item.key">
                                    <tr class="border-t border-gray-100 align-top">
                                        <td class="py-2 pe-2">
                                            <x-buscador-select name-js="`items[${i}][producto_id]`" :opciones="$opcionesProductos" x-model="item.producto_id" class="min-w-64"
                                                               placeholder="— Seleccione el producto —" buscar-placeholder="Nombre, código o categoría..." />
                                            <template x-for="msg in (errores[`items.${i}.producto_id`] || [])"><p class="mt-1 text-xs text-red-600" x-text="msg"></p></template>
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" autocomplete="off" min="1" step="1" :max="info(item)?.max" :name="`items[${i}][cantidad]`" x-model="item.cantidad" required
                                                   :class="excede(item) ? 'border-red-400' : 'border-gray-300'"
                                                   class="block w-full rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                            <p class="mt-1 text-xs text-gray-500" x-text="info(item)?.unidad ?? ''"></p>
                                            <p x-show="excede(item)" class="mt-1 text-xs text-red-600" x-text="info(item)?.saldo !== null && info(item)?.saldo < info(item)?.stock ? 'Supera lo que falta entregar.' : 'Supera el stock disponible.'"></p>
                                            <template x-for="msg in (errores[`items.${i}.cantidad`] || [])"><p class="mt-1 text-xs text-red-600" x-text="msg"></p></template>
                                        </td>
                                        @if ($solicitud)
                                            <td class="px-2 py-2 text-right text-gray-600" x-text="info(item)?.saldo ?? ''"></td>
                                        @endif
                                        <td class="px-2 py-2 text-right text-gray-600">
                                            <span x-show="info(item)" x-text="info(item) ? `${info(item).stock} → ${info(item).stock - (parseInt(item.cantidad) || 0)}` : ''"></span>
                                        </td>
                                        <td class="py-2 text-right">
                                            <button type="button" @click="quitar(i)" x-show="items.length > 1" class="text-red-600 hover:text-red-800" title="Quitar">&times;</button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                            <tfoot>
                                <tr class="border-t border-gray-200 font-semibold">
                                    <td class="py-2 text-right">Total unidades:</td>
                                    <td class="px-2 py-2" x-text="totalUnidades()"></td>
                                    <td colspan="{{ $solicitud ? 3 : 2 }}"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <div class="bg-white p-6 shadow-sm sm:rounded-lg">
                    <x-input-label for="observaciones" value="Observaciones" />
                    <x-textarea-input id="observaciones" name="observaciones" class="mt-1 block w-full">{{ old('observaciones') }}</x-textarea-input>
                    <x-input-error :messages="$errors->get('observaciones')" class="mt-2" />
                </div>

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <a href="{{ $solicitud ? route('solicitudes.show', $solicitud) : route('salidas.index') }}" class="inline-flex items-center justify-center gap-1.5 rounded-lg px-4 py-2 text-sm font-semibold transition ease-in-out duration-150 focus:outline-none focus:ring-4 disabled:opacity-50 border border-gray-200 bg-white text-gray-700 shadow-xs hover:bg-gray-50 hover:border-gray-300 focus:ring-indigo-100">Cancelar</a>
                    <x-primary-button data-confirmar="¿Confirmar la salida?"
                                      data-confirmar-detalle="Se generará el acta de entrega y se descontará el stock. Un acta emitida no se puede editar."
                                      data-confirmar-boton="Sí, registrar">
                        Registrar salida y generar acta
                    </x-primary-button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function salidaForm(itemsIniciales, productos, receptores, porEntregar) {
            let seq = 0;
            return {
                items: itemsIniciales.map(i => ({ ...i, key: seq++ })),
                productos,
                receptores,
                porEntregar,
                departamentoId: @js((string) $departamentoInicial),
                receptorId: @js((string) $receptorInicial),
                nuevoReceptor: @js($nuevoInicial),
                errores: @js($errors->getMessages()),
                // Al cambiar de departamento, la persona elegida ya no corresponde
                init() { this.$watch('departamentoId', () => { this.receptorId = ''; }); },
                receptoresDelDepto() { return this.receptores.filter(r => String(r.departamento_id) === String(this.departamentoId)); },
                info(item) { return this.productos[item.producto_id] ?? null; },
                excede(item) { const p = this.info(item); return p && (parseInt(item.cantidad) || 0) > p.max; },
                agregar() { this.items.push({ producto_id: '', cantidad: 1, key: seq++ }); },
                quitar(i) { this.items.splice(i, 1); },
                totalUnidades() { return this.items.reduce((s, i) => s + (parseInt(i.cantidad) || 0), 0); },
            };
        }
    </script>
</x-app-layout>
