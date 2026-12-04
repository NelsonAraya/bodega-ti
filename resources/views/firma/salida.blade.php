{{--
    Firma del acta de entrega desde el celular (sin iniciar sesión).
    $estado: formulario | listo | error ($problema)
--}}
<x-guest-layout>
    @if ($estado === 'listo')
        <div class="py-4 text-center">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-green-100">
                <svg class="h-8 w-8 text-green-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                </svg>
            </div>
            <h2 class="mt-4 text-lg font-semibold text-gray-800">¡Acta firmada!</h2>
            <p class="mt-2 text-sm text-gray-600">
                El acta de entrega <span class="font-mono font-semibold">{{ $salida->folio }}</span> quedó firmada en el sistema.
            </p>
        </div>

        {{-- Copia del acta firmada por correo (solo desde este mismo celular, poco después de firmar) --}}
        <div class="mt-2 border-t border-gray-100 pt-5">
            @if (session('correo_ok'))
                <div class="rounded-lg bg-green-50 px-4 py-3 text-sm text-green-800">
                    Enviamos el acta firmada a <strong>{{ session('correo_ok') }}</strong>. Revise también la carpeta de correo no deseado.
                </div>
            @endif
            @if (session('correo_error'))
                <div class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('correo_error') }}</div>
            @endif

            @if ($puedeEnviar)
                <form method="POST" action="{{ route('firma.salida.correo', $salida) }}" class="mt-4 space-y-3"
                      x-data="{ enviando: false }" @submit="enviando = true">
                    @csrf
                    <div>
                        <x-input-label for="email" :value="session('correo_ok') ? '¿Enviar a otro correo?' : '¿Quiere recibir el acta firmada en su correo?'" />
                        <x-text-input id="email" name="email" type="email" inputmode="email" class="mt-1 block w-full"
                                      :value="old('email')" placeholder="nombre@correo.cl" required />
                        <x-input-error :messages="$errors->get('email')" class="mt-2" />
                    </div>
                    <x-primary-button class="w-full justify-center py-3 text-base" x-bind:disabled="enviando">
                        <span x-text="enviando ? 'Enviando...' : 'Enviar acta a mi correo'"></span>
                    </x-primary-button>
                </form>
            @endif

            <p class="mt-4 text-center text-sm text-gray-500">Ya puede cerrar esta página.</p>
        </div>
    @elseif ($estado === 'error')
        <div class="py-4 text-center">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-yellow-100">
                <svg class="h-8 w-8 text-yellow-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 6a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 6zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                </svg>
            </div>
            <h2 class="mt-4 text-lg font-semibold text-gray-800">No se puede firmar</h2>
            <p class="mt-2 text-sm text-gray-600">{{ $problema }}</p>
        </div>
    @else
        <div x-data="firmaActa(@js(old('metodo', 'pantalla')))">
            <div class="text-center">
                <p class="text-xs font-medium uppercase tracking-wider text-gray-500">Acta de entrega</p>
                <h2 class="font-mono text-xl font-bold text-gray-800">{{ $salida->folio }}</h2>
                <p class="text-sm text-gray-500">{{ $salida->fecha->format('d-m-Y H:i') }} · {{ $salida->departamento->nombre }}</p>
            </div>

            <div class="mt-4 rounded-lg bg-gray-50 p-3 text-sm">
                <p class="text-gray-600">Recibe: <strong class="text-gray-800">{{ $salida->recibido_por_nombre }}</strong></p>
                <ul class="mt-2 divide-y divide-gray-200">
                    @foreach ($salida->detalles as $detalle)
                        <li class="flex justify-between gap-3 py-1.5">
                            <span class="min-w-0 text-gray-700">{{ $detalle->producto->nombre }}</span>
                            <span class="shrink-0 font-semibold text-gray-800">{{ number_format($detalle->cantidad, 0, ',', '.') }} {{ $detalle->producto->unidad_medida }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <form method="POST" action="{{ request()->fullUrl() }}" enctype="multipart/form-data" class="mt-5 space-y-5" @submit="enviar($event)">
                @csrf
                <input type="hidden" name="metodo" :value="metodo">
                <input type="hidden" name="firma" x-ref="firma">

                {{-- Quién firma: la persona del acta, u otra en su nombre (p. ej. la secretaria) con su propio nombre y RUT --}}
                <div x-data="{ representa: @js((bool) old('representacion')) }" class="space-y-3">
                    <input type="hidden" name="representacion" :value="representa ? 1 : 0">

                    <div x-show="representa" x-cloak class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                        Firma <strong>en representación de {{ $salida->recibido_por_nombre }}</strong>. Escriba sus propios datos: quedarán en el acta.
                    </div>

                    <div x-show="representa" x-cloak>
                        <x-input-label for="firmante_nombre" value="Su nombre completo" />
                        <x-text-input id="firmante_nombre" name="firmante_nombre" class="mt-1 block w-full" :value="old('firmante_nombre')"
                                      maxlength="150" x-bind:required="representa" x-bind:disabled="!representa" />
                        <x-input-error :messages="$errors->get('firmante_nombre')" class="mt-2" />
                    </div>

                    <div>
                        <label for="rut" class="block text-sm font-medium text-gray-700"
                               x-text="representa ? 'Su RUT' : 'Su RUT (para confirmar que es usted)'">Su RUT (para confirmar que es usted)</label>
                        <x-text-input id="rut" name="rut" class="mt-1 block w-full" inputmode="text" :value="old('rut')" placeholder="12.345.678-9" required />
                        <x-input-error :messages="$errors->get('rut')" class="mt-2" />
                    </div>

                    <button type="button" @click="representa = !representa" class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                            x-text="representa ? @js('Soy '.$salida->recibido_por_nombre) : @js('No soy '.$salida->recibido_por_nombre.', firmo en su nombre')">No soy {{ $salida->recibido_por_nombre }}, firmo en su nombre</button>
                </div>

                <div>
                    <p class="mb-2 text-sm font-medium text-gray-700">¿Cómo quiere firmar?</p>
                    <div class="grid grid-cols-2 gap-2 rounded-lg bg-gray-100 p-1 text-sm font-medium">
                        <button type="button" @click="metodo = 'pantalla'; error = ''; $nextTick(() => prepararLienzo(true))"
                                :class="metodo === 'pantalla' ? 'bg-white text-indigo-700 shadow-sm' : 'text-gray-500'"
                                class="rounded-md px-3 py-2 transition">Con el dedo</button>
                        <button type="button" @click="metodo = 'foto'; error = ''"
                                :class="metodo === 'foto' ? 'bg-white text-indigo-700 shadow-sm' : 'text-gray-500'"
                                class="rounded-md px-3 py-2 transition">Foto del acta</button>
                    </div>
                </div>

                {{-- Firma con el dedo --}}
                <div x-show="metodo === 'pantalla'">
                    <div class="relative rounded-lg border-2 border-dashed border-gray-300 bg-white">
                        <canvas x-ref="lienzo" class="block h-48 w-full touch-none"
                                @pointerdown.prevent="empezar($event)" @pointermove.prevent="mover($event)"
                                @pointerup="terminar()" @pointerleave="terminar()" @pointercancel="terminar()"></canvas>
                        <span x-show="vacia" class="pointer-events-none absolute inset-0 flex items-center justify-center text-sm text-gray-400">Firme aquí con el dedo</span>
                        <div class="pointer-events-none absolute inset-x-6 bottom-8 border-b border-gray-200"></div>
                    </div>
                    <div class="mt-2 flex justify-end">
                        <button type="button" @click="limpiar()" class="text-sm font-medium text-gray-500 hover:text-gray-700">Borrar y volver a firmar</button>
                    </div>
                    <x-input-error :messages="$errors->get('firma')" class="mt-1" />
                </div>

                {{-- Foto del acta firmada en papel --}}
                <div x-show="metodo === 'foto'" x-cloak>
                    <p class="mb-2 text-sm text-gray-600">Firme el acta impresa y sáquele una foto completa, con buena luz.</p>
                    <label class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed border-gray-300 bg-white px-4 py-6 text-center text-sm text-gray-600 hover:border-indigo-300">
                        <svg class="h-8 w-8 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0z" />
                        </svg>
                        <span class="font-medium text-indigo-600" x-text="vistaFoto ? 'Sacar otra foto' : 'Sacar foto'"></span>
                        <input type="file" name="foto" x-ref="foto" accept="image/jpeg,image/png" capture="environment" class="sr-only"
                               :disabled="metodo !== 'foto'" @change="alElegirFoto($event)">
                    </label>
                    <img x-show="vistaFoto" :src="vistaFoto" alt="Vista previa de la foto" class="mt-3 max-h-72 w-full rounded-lg object-contain ring-1 ring-gray-200">
                    <x-input-error :messages="$errors->get('foto')" class="mt-2" />
                </div>

                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="conforme" value="1" required class="mt-0.5 rounded border-gray-300 text-indigo-600" @checked(old('conforme'))>
                    <span>Declaro que recibí conforme, en cantidad y estado, los insumos indicados en esta acta.</span>
                </label>
                <x-input-error :messages="$errors->get('conforme')" class="-mt-3" />

                <p x-show="error" x-text="error" class="text-sm text-red-600"></p>

                <x-primary-button class="w-full py-3 text-base" x-bind:disabled="enviando">
                    <span x-text="enviando ? 'Enviando...' : 'Firmar acta'"></span>
                </x-primary-button>

                <p class="text-center text-xs text-gray-400">
                    Junto a la firma se registra la fecha, la hora, su nombre y RUT, y la conexión desde la que firma.
                </p>
            </form>
        </div>
    @endif
</x-guest-layout>
