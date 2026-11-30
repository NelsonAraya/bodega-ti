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
