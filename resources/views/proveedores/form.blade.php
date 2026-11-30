<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">
            {{ $proveedor->exists ? 'Editar proveedor' : 'Nuevo proveedor' }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-3xl sm:px-6 lg:px-8">
            <form method="POST"
                  action="{{ $proveedor->exists ? route('proveedores.update', $proveedor) : route('proveedores.store') }}"
                  class="space-y-6 bg-white p-6 shadow-sm sm:rounded-lg">
                @csrf
                @if ($proveedor->exists) @method('PUT') @endif

                <div class="grid gap-6 sm:grid-cols-3">
                    <div class="sm:col-span-2">
                        <x-input-label for="razon_social" value="Razón social *" />
                        <x-text-input id="razon_social" name="razon_social" class="mt-1 block w-full" :value="old('razon_social', $proveedor->razon_social)" required autofocus />
                        <x-input-error :messages="$errors->get('razon_social')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="rut" value="RUT" />
                        <x-text-input id="rut" name="rut" class="mt-1 block w-full" :value="old('rut', $proveedor->rut_formateado)" placeholder="76.123.456-7" />
                        <x-input-error :messages="$errors->get('rut')" class="mt-2" />
                    </div>
                </div>

                <div class="grid gap-6 sm:grid-cols-3">
                    <div>
                        <x-input-label for="contacto" value="Persona de contacto" />
                        <x-text-input id="contacto" name="contacto" class="mt-1 block w-full" :value="old('contacto', $proveedor->contacto)" />
                        <x-input-error :messages="$errors->get('contacto')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="telefono" value="Teléfono" />
                        <x-text-input id="telefono" name="telefono" class="mt-1 block w-full" :value="old('telefono', $proveedor->telefono)" />
                        <x-input-error :messages="$errors->get('telefono')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="email" value="Correo" />
                        <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $proveedor->email)" />
                        <x-input-error :messages="$errors->get('email')" class="mt-2" />
                    </div>
                </div>

                <div>
                    <x-input-label for="direccion" value="Dirección" />
                    <x-text-input id="direccion" name="direccion" class="mt-1 block w-full" :value="old('direccion', $proveedor->direccion)" />
                    <x-input-error :messages="$errors->get('direccion')" class="mt-2" />
                </div>

                <x-campo-activo :valor="$proveedor->activo" />

                <x-form-acciones :volver="route('proveedores.index')" />
            </form>
        </div>
    </div>
</x-app-layout>
