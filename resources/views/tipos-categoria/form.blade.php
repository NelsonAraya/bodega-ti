<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">
            {{ $tipo->exists ? 'Editar tipo de categoría' : 'Nuevo tipo de categoría' }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-3xl sm:px-6 lg:px-8">
            <form method="POST"
                  action="{{ $tipo->exists ? route('tipos-categoria.update', $tipo) : route('tipos-categoria.store') }}"
                  class="space-y-6 bg-white p-6 shadow-sm sm:rounded-lg">
                @csrf
                @if ($tipo->exists) @method('PUT') @endif

                <div>
                    <x-input-label for="nombre" value="Nombre *" />
                    <x-text-input id="nombre" name="nombre" class="mt-1 block w-full" :value="old('nombre', $tipo->nombre)"
                                  placeholder="Ej.: Computadores, Telefonía, Accesorios" required autofocus />
                    <x-input-error :messages="$errors->get('nombre')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="descripcion" value="Descripción" />
                    <x-text-input id="descripcion" name="descripcion" class="mt-1 block w-full" :value="old('descripcion', $tipo->descripcion)" />
                    <x-input-error :messages="$errors->get('descripcion')" class="mt-2" />
                </div>

                <div>
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" name="cuenta_como_insumo" value="1" @checked(old('cuenta_como_insumo', $tipo->cuenta_como_insumo))
                               class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
                        <span class="text-sm font-medium text-gray-700">Cuenta como insumo en el informe de consumo</span>
                    </label>
                    <p class="mt-1 text-xs text-gray-500">
                        Marcado: sus productos suman en el consumo de insumos (como papel, tinta y tóner) en el informe mensual, los reportes y el Inicio.
                        Sin marcar: se informan en una sección aparte, agrupados por tipo (computadores, celulares, etc.).
                        No se puede cambiar si el tipo ya tiene productos con movimientos.
                    </p>
                    <x-input-error :messages="$errors->get('cuenta_como_insumo')" class="mt-2" />
                </div>

                <x-campo-activo :valor="$tipo->activo" />

                <x-form-acciones :volver="route('tipos-categoria.index')" />
            </form>
        </div>
    </div>
</x-app-layout>
