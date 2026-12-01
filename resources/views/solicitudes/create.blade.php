@php
    $usuario = auth()->user();
    $unidades = $categorias->flatMap->productos->mapWithKeys(fn ($p) => [$p->id => $p->unidad_medida]);
    $itemsIniciales = old('items', [['producto_id' => '', 'cantidad' => 1]]);
    // Si el solicitante tiene un solo centro autorizado, queda elegido
    $centroInicial = old('departamento_id', $departamentos->count() === 1 ? $departamentos->first()->id : '');
@endphp

<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">Nueva solicitud de insumos</h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-4xl sm:px-6 lg:px-8">
            <x-flash />

            @if ($errors->any())
                <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    Revise los campos marcados.
                    @if ($errors->has('items')) {{ $errors->first('items') }} @endif
                </div>
            @endif

            @if ($departamentos->isEmpty())
                <div class="rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    {{ $esBodega ? 'No hay centros de costo activos.' : 'Aún no tiene centros de costo autorizados para pedir. Contacte al administrador de la bodega.' }}
                </div>
            @else
                <form method="POST" action="{{ route('solicitudes.store') }}" x-data="solicitudForm(@js($itemsIniciales), @js($unidades))" class="space-y-6">
                    @csrf

                    <div class="space-y-6 bg-white p-6 shadow-sm sm:rounded-lg">
                        <h3 class="font-semibold text-gray-800">Datos de la solicitud</h3>

                        <div class="grid gap-6 sm:grid-cols-3">
                            <div>
                                <x-input-label value="Fecha y hora" />
                                <x-fecha-automatica />
                            </div>
                            <div class="sm:col-span-2">
                                <x-input-label for="departamento_id" value="¿Para qué centro de costo? *" />
                                <x-buscador-select name="departamento_id" class="mt-1"
                                                   :valor="$centroInicial" placeholder="— Seleccione el centro de costo —"
                                                   buscar-placeholder="Buscar por nombre, sigla o departamento..."
                                                   :opciones="$departamentos->map(fn ($d) => [
                                                       'id' => $d->id,
                                                       'texto' => $d->nombre,
                                                       'detalle' => collect([$d->sigla, $d->area?->nombre])->filter()->join(' · '),
                                                   ])->values()" />
                                @unless ($esBodega)
                                    <p class="mt-1 text-xs text-gray-500">Solo aparecen los centros de costo para los que está autorizado a pedir.</p>
                                @endunless
                                <x-input-error :messages="$errors->get('departamento_id')" class="mt-2" />
                            </div>
                        </div>

                        @if ($esBodega)
                            {{-- La bodega registra a nombre de quien pidió por teléfono, correo, etc. --}}
                            <div class="rounded-md border border-gray-200 p-4">
                                <p class="mb-3 text-sm font-medium text-gray-700">¿Quién solicita? *
                                    <span class="font-normal text-gray-500">(registro a nombre de otra persona)</span></p>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <x-input-label for="solicitante_nombre" value="Nombre completo *" />
                                        <x-text-input id="solicitante_nombre" name="solicitante_nombre" class="mt-1 block w-full" :value="old('solicitante_nombre')" />
                                        <x-input-error :messages="$errors->get('solicitante_nombre')" class="mt-2" />
                                    </div>
                                    <div>
                                        <x-input-label for="medio" value="¿Cómo lo pidió? *" />
                                        <x-select-input id="medio" name="medio" class="mt-1 block w-full">
                                            <option value="">— Seleccione —</option>
                                            @foreach (\App\Models\Solicitud::MEDIOS as $valor => $texto)
                                                @continue($valor === 'sistema')
                                                <option value="{{ $valor }}" @selected(old('medio') === $valor)>{{ $texto }}</option>
                                            @endforeach
                                        </x-select-input>
                                        <x-input-error :messages="$errors->get('medio')" class="mt-2" />
                                    </div>
                                    <div>
                                        <x-input-label for="solicitante_rut" value="RUT" />
                                        <x-text-input id="solicitante_rut" name="solicitante_rut" class="mt-1 block w-full" :value="old('solicitante_rut')" placeholder="12.345.678-9" />
                                        <x-input-error :messages="$errors->get('solicitante_rut')" class="mt-2" />
                                    </div>
                                    <div>
                                        <x-input-label for="solicitante_cargo" value="Cargo" />
                                        <x-text-input id="solicitante_cargo" name="solicitante_cargo" class="mt-1 block w-full" :value="old('solicitante_cargo')" />
                                        <x-input-error :messages="$errors->get('solicitante_cargo')" class="mt-2" />
                                    </div>
                                </div>
                            </div>
                        @else
                            <div class="rounded-md bg-gray-50 px-4 py-3 text-sm text-gray-700">
                                <span class="font-medium">Solicita:</span>
                                {{ $usuario->name }}@if ($usuario->cargo) · {{ $usuario->cargo }}@endif
                                @unless ($usuario->rut)
                                    <span class="ms-2 text-xs text-amber-700">(Complete su RUT y cargo en <a href="{{ route('profile.edit') }}" class="underline">Perfil</a> para que aparezcan en el acta de pedido)</span>
                                @endunless
                            </div>
                        @endif
                    </div>

                    {{-- Detalle --}}
                    <div class="bg-white p-6 shadow-sm sm:rounded-lg">
                        <div class="mb-4 flex items-center justify-between">
                            <h3 class="font-semibold text-gray-800">Productos solicitados</h3>
                            <x-secondary-button type="button" @click="agregar()">+ Agregar producto</x-secondary-button>
                        </div>

                        <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                <tr>
                                    <th class="py-2 pe-2">Producto *</th>
                                    <th class="w-36 px-2 py-2">Cantidad *</th>
                                    <th class="w-10"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(item, i) in items" :key="item.key">
                                    <tr class="border-t border-gray-100 align-top">
                                        <td class="py-2 pe-2">
                                            <select :name="`items[${i}][producto_id]`" x-model="item.producto_id" required
                                                    class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                                <option value="">— Seleccione —</option>
                                                @foreach ($categorias as $categoria)
                                                    <optgroup label="{{ $categoria->nombre }}">
                                                        @foreach ($categoria->productos as $producto)
                                                            <option value="{{ $producto->id }}">{{ $producto->nombre }}{{ $producto->modelo ? ' ('.$producto->modelo.')' : '' }}</option>
                                                        @endforeach
                                                    </optgroup>
                                                @endforeach
                                            </select>
                                            <template x-for="msg in (errores[`items.${i}.producto_id`] || [])"><p class="mt-1 text-xs text-red-600" x-text="msg"></p></template>
                                        </td>
                                        <td class="px-2 py-2">
                                            <input type="number" autocomplete="off" min="1" step="1" :name="`items[${i}][cantidad]`" x-model="item.cantidad" required
                                                   class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                            <p class="mt-1 text-xs text-gray-500" x-text="unidades[item.producto_id] ?? ''"></p>
                                            <template x-for="msg in (errores[`items.${i}.cantidad`] || [])"><p class="mt-1 text-xs text-red-600" x-text="msg"></p></template>
                                        </td>
                                        <td class="py-2 text-right">
                                            <button type="button" @click="quitar(i)" x-show="items.length > 1" class="text-red-600 hover:text-red-800" title="Quitar">&times;</button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                        </div>
                    </div>

                    <div class="bg-white p-6 shadow-sm sm:rounded-lg">
                        <x-input-label for="comentario" value="Comentario para la bodega" />
                        <x-textarea-input id="comentario" name="comentario" class="mt-1 block w-full"
                                          placeholder="Ej: tóner para la impresora de SOME, se terminó el papel, etc.">{{ old('comentario') }}</x-textarea-input>
                        <x-input-error :messages="$errors->get('comentario')" class="mt-2" />
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-3">
                        <a href="{{ route('solicitudes.index') }}" class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm font-semibold text-gray-700 shadow-xs transition hover:border-gray-300 hover:bg-gray-50">Cancelar</a>
                        <x-primary-button>Enviar solicitud</x-primary-button>
                    </div>
                </form>
            @endif
        </div>
    </div>

    <script>
        function solicitudForm(itemsIniciales, unidades) {
            let seq = 0;
            return {
                items: itemsIniciales.map(i => ({ ...i, key: seq++ })),
                unidades,
                errores: @js($errors->getMessages()),
                agregar() { this.items.push({ producto_id: '', cantidad: 1, key: seq++ }); },
                quitar(i) { this.items.splice(i, 1); },
            };
        }
    </script>
</x-app-layout>
