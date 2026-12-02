<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">
            {{ $categoria->exists ? 'Editar categoría' : 'Nueva categoría' }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-3xl sm:px-6 lg:px-8">
            <form method="POST"
                  action="{{ $categoria->exists ? route('categorias.update', $categoria) : route('categorias.store') }}"
                  class="space-y-6 bg-white p-6 shadow-sm sm:rounded-lg">
                @csrf
                @if ($categoria->exists) @method('PUT') @endif

                <div>
                    <x-input-label for="nombre" value="Nombre *" />
                    <x-text-input id="nombre" name="nombre" class="mt-1 block w-full" :value="old('nombre', $categoria->nombre)" required autofocus />
                    <x-input-error :messages="$errors->get('nombre')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="tipo_categoria_id" value="Tipo *" />
                    <x-select-input id="tipo_categoria_id" name="tipo_categoria_id" class="mt-1 block w-full" required>
                        <option value="">— Seleccione —</option>
                        @foreach ($tipos as $tipo)
                            <option value="{{ $tipo->id }}" @selected(old('tipo_categoria_id', $categoria->tipo_categoria_id) == $tipo->id)>
                                {{ $tipo->nombre }} ({{ $tipo->cuenta_como_insumo ? 'consumo de insumos' : 'se informa aparte' }})
                            </option>
                        @endforeach
                    </x-select-input>
                    <p class="mt-1 text-xs text-gray-500">
                        El tipo decide si los productos de la categoría suman en el consumo de insumos del informe mensual o se informan aparte.
                        Los tipos se administran en Mantenedores → Tipos de categoría. No se puede cambiar si la categoría ya tiene movimientos.
                    </p>
                    <x-input-error :messages="$errors->get('tipo_categoria_id')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="descripcion" value="Descripción" />
                    <x-text-input id="descripcion" name="descripcion" class="mt-1 block w-full" :value="old('descripcion', $categoria->descripcion)" />
                    <x-input-error :messages="$errors->get('descripcion')" class="mt-2" />
                </div>

                <x-campo-activo :valor="$categoria->activo" />

                <x-form-acciones :volver="route('categorias.index')" />
            </form>
        </div>
    </div>
</x-app-layout>
