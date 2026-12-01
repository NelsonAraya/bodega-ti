@php
    $productosInfo = $categorias->flatMap->productos->mapWithKeys(fn ($p) => [
        $p->id => ['unidad' => $p->unidad_medida, 'stock' => $p->stock_actual, 'precio' => $p->precio_referencia !== null ? (int) $p->precio_referencia : null],
    ]);
    $contactos = $proveedores->mapWithKeys(fn ($p) => [$p->id => $p->contacto]);
    // Opciones del buscador de productos: se busca por nombre, código y categoría
    $opcionesProductos = $categorias->flatMap(fn ($c) => $c->productos->map(fn ($p) => [
        'id' => $p->id, 'texto' => $p->nombre, 'detalle' => $p->codigo.' · '.$c->nombre, 'claves' => $p->codigo,
    ]))->sortBy('texto', SORT_NATURAL | SORT_FLAG_CASE)->values();
    $itemsIniciales = old('items', [['producto_id' => '', 'cantidad' => 1, 'precio_unitario' => '']]);
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">Nueva entrada a bodega</h2>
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

            <form method="POST" action="{{ route('entradas.store') }}"
                  x-data="entradaForm(@js($itemsIniciales), @js($productosInfo), @js($contactos))"
                  class="space-y-6">
                @csrf

                {{-- Cabecera del acta --}}
                <div class="space-y-6 bg-white p-6 shadow-sm sm:rounded-lg">
                    <h3 class="font-semibold text-gray-800">Datos de la recepción</h3>

                    <div class="grid gap-6 sm:grid-cols-3">
                        <div>
                            <x-input-label value="Fecha y hora de recepción" />
                            <x-fecha-automatica />
                        </div>
                        <div>
                            <x-input-label for="tipo_documento" value="Tipo de documento *" />
                            <x-select-input id="tipo_documento" name="tipo_documento" class="mt-1 block w-full" required>
                                @foreach (config('bodega.tipos_documento_entrada') as $tipo)
                                    <option value="{{ $tipo }}" @selected(old('tipo_documento', 'Factura') === $tipo)>{{ $tipo }}</option>
                                @endforeach
                            </x-select-input>
                            <x-input-error :messages="$errors->get('tipo_documento')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="numero_documento" value="N° de documento" />
                            <x-text-input id="numero_documento" name="numero_documento" class="mt-1 block w-full" :value="old('numero_documento')" placeholder="Ej: 12345" />
                            <x-input-error :messages="$errors->get('numero_documento')" class="mt-2" />
                        </div>
                    </div>

                    <div>
                        <x-input-label for="proveedor_id" value="Proveedor" />
                        <x-select-input id="proveedor_id" name="proveedor_id" class="mt-1 block w-full" x-model="proveedorId" @change="sugerirContacto()">
                            <option value="">— Sin proveedor (inventario inicial, traspaso, etc.) —</option>
                            @foreach ($proveedores as $proveedor)
                                <option value="{{ $proveedor->id }}" @selected(old('proveedor_id') == $proveedor->id)>
                                    {{ $proveedor->razon_social }}{{ $proveedor->rut ? ' · '.$proveedor->rut_formateado : '' }}
                                </option>
                            @endforeach
                        </x-select-input>
                        @can('administrar')
                            <p class="mt-1 text-xs text-gray-500">¿No está en la lista? <a href="{{ route('proveedores.create') }}" class="text-indigo-600 underline">Crear proveedor</a></p>
                        @else
                            <p class="mt-1 text-xs text-gray-500">¿No está en la lista? Pida al administrador que lo agregue en Mantenedores → Proveedores.</p>
                        @endcan
                        <x-input-error :messages="$errors->get('proveedor_id')" class="mt-2" />
                    </div>

                    <div class="grid gap-6 sm:grid-cols-3">
                        <div>
                            <x-input-label for="entregado_por_nombre" value="Nombre de quien entrega *" />
                            <x-text-input id="entregado_por_nombre" name="entregado_por_nombre" class="mt-1 block w-full"
                                          x-ref="entregadoPor" :value="old('entregado_por_nombre')" required />
                            <x-input-error :messages="$errors->get('entregado_por_nombre')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="entregado_por_rut" value="RUT de quien entrega" />
                            <x-text-input id="entregado_por_rut" name="entregado_por_rut" class="mt-1 block w-full" :value="old('entregado_por_rut')" placeholder="12.345.678-9" />
                            <x-input-error :messages="$errors->get('entregado_por_rut')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="entregado_por_cargo" value="Cargo / Empresa" />
                            <x-text-input id="entregado_por_cargo" name="entregado_por_cargo" class="mt-1 block w-full" :value="old('entregado_por_cargo')" placeholder="Ej: Repartidor" />
                            <x-input-error :messages="$errors->get('entregado_por_cargo')" class="mt-2" />
                        </div>
                    </div>

                    <div class="rounded-md bg-gray-50 px-4 py-3 text-sm text-gray-700">
                        <span class="font-medium">Recibe en bodega:</span>
                        {{ auth()->user()->name }}
                        @if (auth()->user()->cargo) · {{ auth()->user()->cargo }} @endif
                        @unless (auth()->user()->rut)
                            <span class="ms-2 text-xs text-amber-700">(Complete su RUT y cargo en <a href="{{ route('profile.edit') }}" class="underline">Perfil</a> para que aparezcan en el acta)</span>
                        @endunless
                    </div>
                </div>

                {{-- Detalle de productos --}}
                <div class="bg-white p-6 shadow-sm sm:rounded-lg">
                    <div class="mb-4 flex items-center justify-between">
                        <h3 class="font-semibold text-gray-800">Productos recibidos</h3>
                        <x-secondary-button type="button" @click="agregar()">+ Agregar producto</x-secondary-button>
                    </div>

                    {{-- En pantallas grandes sin recorte, para que la lista del buscador se vea completa --}}
                    <div class="overflow-x-auto md:overflow-visible">
                        <table class="min-w-full text-sm">
                            <thead class="text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                <tr>
                                    <th class="py-2 pe-2">Producto *</th>
                                    <th class="w-28 px-2 py-2">Cantidad *</th>
                                    <th class="w-36 px-2 py-2">Precio unit. ($)</th>
                                    <th class="w-32 px-2 py-2 text-right">Stock actual</th>
                                    <th class="w-10"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(item, i) in items" :key="item.key">
                                    <tr class="border-t border-gray-100 align-top">
                                        <td class="py-2 pe-2">
                                            <x-buscador-select name-js="`items[${i}][producto_id]`" :opciones="$opcionesProductos" x-model="item.producto_id"
                                                               @elegido="alCambiarProducto(item)" class="min-w-64"
                                                               placeholder="— Seleccione el producto —" buscar-placeholder="Nombre, código o categoría..." />
                                            <template x-for="msg in (errores[`items.${i}.producto_id`] || [])"><p class="mt-1 text-xs text-red-600" x-text="msg"></p></template>
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" autocomplete="off" min="1" step="1" :name="`items[${i}][cantidad]`" x-model="item.cantidad" required
                                                   class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                            <p class="mt-1 text-xs text-gray-500" x-text="info(item)?.unidad ?? ''"></p>
                                            <template x-for="msg in (errores[`items.${i}.cantidad`] || [])"><p class="mt-1 text-xs text-red-600" x-text="msg"></p></template>
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" autocomplete="off" min="0" step="1" :name="`items[${i}][precio_unitario]`" x-model="item.precio_unitario" placeholder="Opcional"
                                                   class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                        </td>
                                        <td class="px-2 py-2 text-right text-gray-600">
                                            <span x-show="info(item)" x-text="info(item) ? `${info(item).stock} → ${info(item).stock + (parseInt(item.cantidad) || 0)}` : ''"></span>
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
                                    <td class="px-2 py-2" x-text="totalMonto() ? '$ ' + totalMonto().toLocaleString('es-CL') : ''"></td>
                                    <td colspan="2"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <div class="bg-white p-6 shadow-sm sm:rounded-lg">
                    <x-input-label for="observaciones" value="Observaciones" />
                    <x-textarea-input id="observaciones" name="observaciones" class="mt-1 block w-full" placeholder="Ej: Caja con daño leve, se recibe conforme.">{{ old('observaciones') }}</x-textarea-input>
                    <x-input-error :messages="$errors->get('observaciones')" class="mt-2" />
                </div>

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <a href="{{ route('entradas.index') }}" class="inline-flex items-center justify-center gap-1.5 rounded-lg px-4 py-2 text-sm font-semibold transition ease-in-out duration-150 focus:outline-none focus:ring-4 disabled:opacity-50 border border-gray-200 bg-white text-gray-700 shadow-xs hover:bg-gray-50 hover:border-gray-300 focus:ring-indigo-100">Cancelar</a>
                    <x-primary-button data-confirmar="¿Confirmar la entrada?"
                                      data-confirmar-detalle="Se generará el acta de recepción y se sumará el stock. Un acta emitida no se puede editar."
                                      data-confirmar-boton="Sí, registrar">
                        Registrar entrada y generar acta
                    </x-primary-button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function entradaForm(itemsIniciales, productos, contactos) {
            let seq = 0;
            return {
                items: itemsIniciales.map(i => ({ ...i, key: seq++ })),
                productos,
                contactos,
                proveedorId: @js((string) old('proveedor_id', '')),
                errores: @js($errors->getMessages()),
                info(item) { return this.productos[item.producto_id] ?? null; },
                agregar() { this.items.push({ producto_id: '', cantidad: 1, precio_unitario: '', key: seq++ }); },
                quitar(i) { this.items.splice(i, 1); },
                alCambiarProducto(item) {
                    const p = this.info(item);
                    if (p && p.precio !== null && item.precio_unitario === '') item.precio_unitario = p.precio;
                },
                sugerirContacto() {
                    const contacto = this.contactos[this.proveedorId];
                    if (contacto && !this.$refs.entregadoPor.value) this.$refs.entregadoPor.value = contacto;
                },
                totalUnidades() { return this.items.reduce((s, i) => s + (parseInt(i.cantidad) || 0), 0); },
                totalMonto() { return this.items.reduce((s, i) => s + (parseInt(i.cantidad) || 0) * (parseFloat(i.precio_unitario) || 0), 0); },
            };
        }
    </script>
</x-app-layout>
