<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Profile') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    @include('profile.partials.update-profile-information-form')
                </div>
            </div>

            @can('operar')
                <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                    <div class="max-w-xl">
                        @include('profile.partials.firma-form')
                    </div>
                </div>
            @endcan

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    @include('profile.partials.update-password-form')
                </div>
            </div>

            {{-- Rol (solo informativo; lo cambia un administrador). Las cuentas no se eliminan: se desactivan. --}}
            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    <h2 class="text-lg font-medium text-gray-900">Rol en el sistema</h2>
                    <p class="mt-1 text-sm text-gray-600">
                        <span class="font-semibold">{{ auth()->user()->rol_texto }}</span>:
                        {{ \App\Models\User::DESCRIPCION_ROLES[auth()->user()->rol] ?? '' }}
                    </p>
                    <p class="mt-2 text-xs text-gray-500">El rol lo asigna un administrador. Las cuentas no se eliminan; si ya no se usan, un administrador las desactiva.</p>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
