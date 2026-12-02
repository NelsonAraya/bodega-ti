<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">
            {{ $producto->exists ? 'Editar producto' : 'Nuevo producto' }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-4xl sm:px-6 lg:px-8">
            <form method="POST"
                  action="{{ $producto->exists ? route('productos.update', $producto) : route('productos.store') }}"
                  class="space-y-6 bg-white p-6 shadow-sm sm:rounded-lg">
                @csrf
                @if ($producto->exists) @method('PUT') @endif

                <div class="grid gap-6 sm:grid-cols-3">
                    <div>
                        <x-input-label for="codigo" value="Código" />
                        <x-text-input id="codigo" name="codigo" class="mt-1 block w-full" :value="old('codigo', $producto->codigo)" placeholder="Automático si se deja vacío" />
                        <x-input-error :messages="$errors->get('codigo')" class="mt-2" />
                    </div>
                    <div class="sm:col-span-2">
                        <x-input-label for="nombre" value="Nombre *" />
                        <x-text-input id="nombre" name="nombre" class="mt-1 block w-full" :value="old('nombre', $producto->nombre)" required autofocus placeholder="Ej: Resma papel carta 75 g" />
                        <x-input-error :messages="$errors->get('nombre')" class="mt-2" />
                    </div>
                </div>

                <div class="grid gap-6 sm:grid-cols-2">
                    <div>
                        <x-input-label for="categoria_id" value="Categoría *" />
                        <x-select-input id="categoria_id" name="categoria_id" class="mt-1 block w-full" required>
                            <option value="">— Seleccione —</option>
                            @foreach ($categorias->groupBy(fn ($c) => $c->tipoCategoria?->nombre ?? 'Sin tipo') as $tipo => $grupo)
                                <optgroup label="{{ $tipo }}">
                                    @foreach ($grupo as $categoria)
                                        <option value="{{ $categoria->id }}" @selected(old('categoria_id', $producto->categoria_id) == $categoria->id)>{{ $categoria->nombre }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </x-select-input>
                        <x-input-error :messages="$errors->get('categoria_id')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="unidad_medida" value="Unidad de medida *" />
                        <x-select-input id="unidad_medida" name="unidad_medida" class="mt-1 block w-full" required>
                            @foreach (\App\Models\Producto::UNIDADES as $unidad)
                                <option value="{{ $unidad }}" @selected(old('unidad_medida', $producto->unidad_medida) === $unidad)>{{ $unidad }}</option>
                            @endforeach
                        </x-select-input>
                        <x-input-error :messages="$errors->get('unidad_medida')" class="mt-2" />
                    </div>
                </div>

                <fieldset class="rounded-md border border-gray-200 p-4">
                    <legend class="px-2 text-sm font-medium text-gray-700">Datos técnicos (tintas y tóner, opcional)</legend>
                    <div class="grid gap-6 sm:grid-cols-3">
                        <div>
                            <x-input-label for="marca" value="Marca" />
                            <x-text-input id="marca" name="marca" class="mt-1 block w-full" :value="old('marca', $producto->marca)" placeholder="Ej: HP, Epson, Brother" />
                            <x-input-error :messages="$errors->get('marca')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="modelo" value="Modelo" />
                            <x-text-input id="modelo" name="modelo" class="mt-1 block w-full" :value="old('modelo', $producto->modelo)" placeholder="Ej: 664, T544, TN-1060" />
                            <x-input-error :messages="$errors->get('modelo')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="color" value="Color" />
                            <x-text-input id="color" name="color" class="mt-1 block w-full" :value="old('color', $producto->color)" list="colores" />
                            <datalist id="colores">
                                <option value="Negro"><option value="Cian"><option value="Magenta"><option value="Amarillo"><option value="Tricolor">
                            </datalist>
                            <x-input-error :messages="$errors->get('color')" class="mt-2" />
                        </div>
                    </div>
                    <div class="mt-6">
                        <x-input-label for="impresora_compatible" value="Impresora(s) compatible(s)" />
                        <x-text-input id="impresora_compatible" name="impresora_compatible" class="mt-1 block w-full" :value="old('impresora_compatible', $producto->impresora_compatible)" placeholder="Ej: Epson L3250, L3210" />
                        <x-input-error :messages="$errors->get('impresora_compatible')" class="mt-2" />
                    </div>
                </fieldset>

                <div class="grid gap-6 sm:grid-cols-3">
                    <div>
                        <x-input-label value="Stock actual" />
                        <div class="mt-1 rounded-md border border-gray-200 bg-gray-50 px-3 py-2 text-gray-700">
                            {{ number_format($producto->stock_actual ?? 0, 0, ',', '.') }}
                        </div>
                        <p class="mt-1 text-xs text-gray-500">Se actualiza con Entradas y Salidas.</p>
                    </div>
                    <div>
                        <x-input-label for="stock_minimo" value="Stock mínimo (alerta) *" />
                        <x-text-input id="stock_minimo" name="stock_minimo" type="number" min="0" class="mt-1 block w-full" :value="old('stock_minimo', $producto->stock_minimo)" required />
                        <x-input-error :messages="$errors->get('stock_minimo')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="precio_referencia" value="Precio referencia ($)" />
                        <x-text-input id="precio_referencia" name="precio_referencia" type="number" min="0" step="1" class="mt-1 block w-full" :value="old('precio_referencia', $producto->precio_referencia !== null ? (int) $producto->precio_referencia : null)" />
                        <x-input-error :messages="$errors->get('precio_referencia')" class="mt-2" />
                    </div>
                </div>

                <div>
                    <x-input-label for="descripcion" value="Descripción / observaciones" />
                    <x-textarea-input id="descripcion" name="descripcion" class="mt-1 block w-full">{{ old('descripcion', $producto->descripcion) }}</x-textarea-input>
                    <x-input-error :messages="$errors->get('descripcion')" class="mt-2" />
                </div>

                <x-campo-activo :valor="$producto->activo" />

                <x-form-acciones :volver="route('productos.index')" />
            </form>
        </div>
    </div>
</x-app-layout>
