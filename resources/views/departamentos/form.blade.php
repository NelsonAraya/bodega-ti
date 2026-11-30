<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">
            {{ $departamento->exists ? 'Editar centro de costo' : 'Nuevo centro de costo' }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-3xl sm:px-6 lg:px-8">
            <form method="POST"
                  action="{{ $departamento->exists ? route('departamentos.update', $departamento) : route('departamentos.store') }}"
                  class="space-y-6 bg-white p-6 shadow-sm sm:rounded-lg">
                @csrf
                @if ($departamento->exists) @method('PUT') @endif

                <div class="grid gap-6 sm:grid-cols-3">
                    <div class="sm:col-span-2">
                        <x-input-label for="nombre" value="Nombre *" />
                        <x-text-input id="nombre" name="nombre" class="mt-1 block w-full" :value="old('nombre', $departamento->nombre)" required autofocus />
                        <x-input-error :messages="$errors->get('nombre')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="sigla" value="Sigla" />
                        <x-text-input id="sigla" name="sigla" class="mt-1 block w-full uppercase" :value="old('sigla', $departamento->sigla)" />
                        <x-input-error :messages="$errors->get('sigla')" class="mt-2" />
                    </div>
                </div>

                <div class="grid gap-6 sm:grid-cols-2">
                    <div>
                        <x-input-label for="area_id" value="Departamento" />
                        <x-select-input id="area_id" name="area_id" class="mt-1 block w-full">
                            <option value="">— Seleccione —</option>
                            @foreach ($areas as $area)
                                <option value="{{ $area->id }}" @selected(old('area_id', $departamento->area_id) == $area->id)>{{ $area->nombre }}{{ $area->activo ? '' : ' (inactivo)' }}</option>
                            @endforeach
                        </x-select-input>
                        <p class="mt-1 text-xs text-gray-400">¿Falta un departamento? Agréguelo en <a href="{{ route('areas.index') }}" class="text-indigo-600 hover:text-indigo-800">Mantenedores → Departamentos</a>.</p>
                        <x-input-error :messages="$errors->get('area_id')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="responsable" value="Jefatura / Responsable" />
                        <x-text-input id="responsable" name="responsable" class="mt-1 block w-full" :value="old('responsable', $departamento->responsable)" />
                        <x-input-error :messages="$errors->get('responsable')" class="mt-2" />
                    </div>
                </div>

                <div class="grid gap-6 sm:grid-cols-2">
                    <div>
                        <x-input-label for="telefono" value="Teléfono / Anexo" />
                        <x-text-input id="telefono" name="telefono" class="mt-1 block w-full" :value="old('telefono', $departamento->telefono)" />
                        <x-input-error :messages="$errors->get('telefono')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="email" value="Correo" />
                        <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $departamento->email)" />
                        <x-input-error :messages="$errors->get('email')" class="mt-2" />
                    </div>
                </div>

                <div>
                    <x-input-label for="direccion" value="Dirección" />
                    <x-text-input id="direccion" name="direccion" class="mt-1 block w-full" :value="old('direccion', $departamento->direccion)" />
                    <x-input-error :messages="$errors->get('direccion')" class="mt-2" />
                </div>

                <x-campo-activo :valor="$departamento->activo" />

                <x-form-acciones :volver="route('departamentos.index')" />
            </form>
        </div>
    </div>
</x-app-layout>
