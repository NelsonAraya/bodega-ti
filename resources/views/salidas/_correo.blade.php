{{--
    Envío del acta de entrega firmada por correo (2026-12-01).
    - Botón «Enviar por correo» (bodega) en el encabezado abre el modal 'enviar-correo' (definido aquí).
    - Historial de envíos (visible para todos los que ven el acta).
--}}
@use('App\Models\SalidaCorreo')

@if ($salida->admiteCorreo())
    @can('operar')
        <x-modal name="enviar-correo" :show="$errors->correo->isNotEmpty()" maxWidth="md" focusable>
            <form method="POST" action="{{ route('salidas.correo', $salida) }}" class="p-6"
                  x-data="{ enviando: false }" @submit="enviando = true">
                @csrf
                <h2 class="text-lg font-semibold text-gray-800">Enviar acta {{ $salida->folio }} por correo</h2>
                <p class="mt-1 text-sm text-gray-600">
                    Se envía el acta en PDF con las firmas{{ $salida->archivo_firmado ? ' y la foto o escaneo del acta firmada' : '' }}.
                </p>

                <div class="mt-4">
                    <x-input-label for="email" value="Correo" />
                    <x-text-input id="email" name="email" type="email" class="mt-1 block w-full"
                                  :value="old('email', $salida->receptor?->email)" placeholder="nombre@correo.cl" required />
                    <x-input-error :messages="$errors->correo->get('email')" class="mt-2" />
                    @if ($salida->receptor?->email)
                        <p class="mt-1 text-xs text-gray-500">Correo registrado de {{ $salida->recibido_por_nombre }}. Puede cambiarlo.</p>
                    @endif
                </div>

                <div class="mt-6 flex justify-end gap-3">
                    <x-secondary-button x-on:click="$dispatch('close')">Cancelar</x-secondary-button>
                    <x-primary-button x-bind:disabled="enviando">
                        <span x-text="enviando ? 'Enviando...' : 'Enviar'"></span>
                    </x-primary-button>
                </div>
            </form>
        </x-modal>
    @endcan
@endif

@if ($salida->correos->isNotEmpty())
    <div class="bg-white p-6 text-sm shadow-sm sm:rounded-lg">
        <h3 class="mb-3 text-base font-semibold text-gray-800">Enviada por correo</h3>
        <ul class="divide-y divide-gray-100">
            @foreach ($salida->correos as $envio)
                <li class="flex flex-wrap justify-between gap-2 py-2">
                    <span class="font-medium text-gray-800">{{ $envio->email }}</span>
                    <span class="text-gray-500">
                        {{ $envio->created_at->format('d-m-Y H:i') }} ·
                        {{ $envio->origen === 'bodega' && $envio->usuario ? 'Enviado por '.$envio->usuario->name : SalidaCorreo::ORIGENES[$envio->origen] ?? $envio->origen }}
                    </span>
                </li>
            @endforeach
        </ul>
    </div>
@endif
