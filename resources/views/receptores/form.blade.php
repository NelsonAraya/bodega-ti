<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">
            {{ $receptor->exists ? 'Editar receptor' : 'Nuevo receptor' }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-3xl sm:px-6 lg:px-8">
            <form method="POST"
                  action="{{ $receptor->exists ? route('receptores.update', $receptor) : route('receptores.store') }}"
                  class="space-y-6 bg-white p-6 shadow-sm sm:rounded-lg">
                @csrf
                @if ($receptor->exists) @method('PUT') @endif

                <div class="grid gap-6 sm:grid-cols-3">
                    <div class="sm:col-span-2">
                        <x-input-label for="nombre" value="Nombre completo *" />
                        <x-text-input id="nombre" name="nombre" class="mt-1 block w-full" :value="old('nombre', $receptor->nombre)" required autofocus />
                        <x-input-error :messages="$errors->get('nombre')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="rut" value="RUT" />
                        <x-text-input id="rut" name="rut" class="mt-1 block w-full" :value="old('rut', $receptor->rut_formateado)" placeholder="12.345.678-9" />
                        <x-input-error :messages="$errors->get('rut')" class="mt-2" />
                    </div>
                </div>

                <div class="grid gap-6 sm:grid-cols-2">
                    <div>
                        <x-input-label for="departamento_id" value="Centro de costo *" />
                        <x-select-input id="departamento_id" name="departamento_id" class="mt-1 block w-full" required>
                            <option value="">— Seleccione —</option>
                            @foreach ($departamentos as $departamento)
                                <option value="{{ $departamento->id }}" @selected(old('departamento_id', $receptor->departamento_id) == $departamento->id)>{{ $departamento->nombre }}</option>
                            @endforeach
                        </x-select-input>
                        <x-input-error :messages="$errors->get('departamento_id')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="cargo" value="Cargo" />
                        <x-text-input id="cargo" name="cargo" class="mt-1 block w-full" :value="old('cargo', $receptor->cargo)" />
                        <x-input-error :messages="$errors->get('cargo')" class="mt-2" />
                    </div>
                </div>

                <div class="grid gap-6 sm:grid-cols-2">
                    <div>
                        <x-input-label for="email" value="Correo" />
                        <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $receptor->email)" />
                        <x-input-error :messages="$errors->get('email')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="telefono" value="Teléfono / Anexo" />
                        <x-text-input id="telefono" name="telefono" class="mt-1 block w-full" :value="old('telefono', $receptor->telefono)" />
                        <x-input-error :messages="$errors->get('telefono')" class="mt-2" />
                    </div>
                </div>

                <x-campo-activo :valor="$receptor->activo" />

                <x-form-acciones :volver="route('receptores.index')" />
            </form>
        </div>
    </div>
</x-app-layout>
