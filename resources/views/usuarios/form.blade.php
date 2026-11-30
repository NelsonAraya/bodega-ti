<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">
            {{ $usuario->exists ? 'Editar usuario' : 'Nuevo usuario' }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-3xl sm:px-6 lg:px-8">
            <x-flash />

            <form method="POST" x-data="{ rol: @js(old('rol', $usuario->rol)), filtro: '' }"
                  action="{{ $usuario->exists ? route('usuarios.update', $usuario) : route('usuarios.store') }}"
                  class="space-y-6 bg-white p-6 shadow-sm sm:rounded-lg">
                @csrf
                @if ($usuario->exists) @method('PUT') @endif

                <div class="grid gap-6 sm:grid-cols-2">
                    <div>
                        <x-input-label for="name" value="Nombre completo *" />
                        <x-text-input id="name" name="name" class="mt-1 block w-full" :value="old('name', $usuario->name)" required autofocus />
                        <x-input-error :messages="$errors->get('name')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="email" value="Correo (para ingresar) *" />
                        <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $usuario->email)" required />
                        <x-input-error :messages="$errors->get('email')" class="mt-2" />
                    </div>
                </div>

                <div class="grid gap-6 sm:grid-cols-2">
                    <div>
                        <x-input-label for="rut" value="RUT" />
                        <x-text-input id="rut" name="rut" class="mt-1 block w-full" :value="old('rut', $usuario->rut_formateado)" placeholder="12.345.678-9" />
                        <x-input-error :messages="$errors->get('rut')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="cargo" value="Cargo" />
                        <x-text-input id="cargo" name="cargo" class="mt-1 block w-full" :value="old('cargo', $usuario->cargo)" />
                        <x-input-error :messages="$errors->get('cargo')" class="mt-2" />
                    </div>
                </div>
                <p class="-mt-3 text-xs text-gray-500">El RUT y el cargo aparecen en las firmas de las actas que registre este usuario.</p>

                <fieldset>
                    <legend class="block text-sm font-medium text-gray-700">Rol *</legend>
                    <div class="mt-2 space-y-2">
                        @foreach (\App\Models\User::ROLES as $valor => $texto)
                            <label class="flex cursor-pointer items-start gap-3 rounded-md border border-gray-200 p-3 hover:bg-gray-50">
                                <input type="radio" name="rol" value="{{ $valor }}" x-model="rol" @checked(old('rol', $usuario->rol) === $valor)
                                       class="mt-0.5 border-gray-300 text-indigo-600 focus:ring-indigo-500" required>
                                <span>
                                    <span class="block text-sm font-medium text-gray-900">{{ $texto }}</span>
                                    <span class="block text-xs text-gray-500">{{ \App\Models\User::DESCRIPCION_ROLES[$valor] }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <x-input-error :messages="$errors->get('rol')" class="mt-2" />
                </fieldset>

                {{-- Centros de costo autorizados (solo rol solicitante) --}}
                @php($marcados = array_map('intval', old('centros', $asignados)))
                <fieldset x-show="rol === 'solicitante'" x-cloak class="rounded-md border border-gray-200 p-4">
                    <legend class="px-1 text-sm font-medium text-gray-700">Centros de costo para los que puede pedir *</legend>
                    <p class="mb-3 text-xs text-gray-500">Al hacer una solicitud elegirá uno de estos. Marque todos los que correspondan.</p>
                    <x-text-input x-model="filtro" placeholder="Filtrar por nombre, sigla o departamento..." class="mb-3 block w-full text-sm" />
                    <div class="grid max-h-72 gap-1 overflow-y-auto sm:grid-cols-2">
                        @foreach ($centros as $centro)
                            @php($claves = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($centro->nombre.' '.$centro->sigla.' '.$centro->area?->nombre)))
                            <label x-show="!filtro || @js($claves).includes(filtro.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''))"
                                   class="flex cursor-pointer items-start gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-gray-50">
                                <input type="checkbox" name="centros[]" value="{{ $centro->id }}" @checked(in_array($centro->id, $marcados, true))
                                       class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                <span>
                                    {{ $centro->nombre }}
                                    <span class="block text-xs text-gray-500">{{ collect([$centro->sigla, $centro->area?->nombre])->filter()->join(' · ') }}{{ $centro->activo ? '' : ' · inactivo' }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <x-input-error :messages="$errors->get('centros')" class="mt-2" />
                </fieldset>

                <div class="grid gap-6 sm:grid-cols-2">
                    <div>
                        <x-input-label for="password" :value="$usuario->exists ? 'Nueva contraseña (dejar en blanco para no cambiarla)' : 'Contraseña inicial *'" />
                        <x-text-input id="password" name="password" type="password" class="mt-1 block w-full" autocomplete="new-password" :required="! $usuario->exists" />
                        <x-input-error :messages="$errors->get('password')" class="mt-2" />
                    </div>
                    <div>
                        <x-input-label for="password_confirmation" value="Repetir contraseña" />
                        <x-text-input id="password_confirmation" name="password_confirmation" type="password" class="mt-1 block w-full" autocomplete="new-password" />
                    </div>
                </div>
                <p class="-mt-3 text-xs text-gray-500">Mínimo 10 caracteres, con letras y números. El usuario puede cambiarla después en su Perfil.</p>

                <div>
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" name="activo" value="1" @checked(old('activo', $usuario->activo))
                               class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
                        <span class="text-sm text-gray-700">Activo (puede ingresar al sistema)</span>
                    </label>
                    <p class="mt-1 text-xs text-gray-500">Un usuario desactivado no puede ingresar, pero sus actas e historial se conservan.</p>
                </div>

                <x-form-acciones :volver="route('usuarios.index')" />
            </form>
        </div>
    </div>
</x-app-layout>
