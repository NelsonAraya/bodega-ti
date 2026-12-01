{{--
    Firma de quien emite las actas (usuario de bodega). Se copia en cada acta NUEVA de entrega y de recepción;
    las actas ya emitidas no cambian. Reutiliza el componente Alpine `firmaActa` (recuadro para firmar / imagen).
--}}
<section>
    <header>
        <h2 class="text-lg font-medium text-gray-900">Mi firma para las actas</h2>
        <p class="mt-1 text-sm text-gray-600">
            Aparecerá sobre su nombre en las actas de entrega y de recepción que emita desde ahora.
            Las actas ya emitidas no cambian.
        </p>
    </header>

    @if (session('status') === 'firma-guardada')
        <p class="mt-3 rounded-md bg-green-50 px-3 py-2 text-sm text-green-800 ring-1 ring-inset ring-green-200">Firma guardada. Se usará en las próximas actas.</p>
    @elseif (session('status') === 'firma-borrada')
        <p class="mt-3 rounded-md bg-gray-50 px-3 py-2 text-sm text-gray-700 ring-1 ring-inset ring-gray-200">Firma borrada. Las próximas actas saldrán con la línea en blanco para firmar a mano.</p>
    @endif

    @if ($user->firma)
        <div class="mt-4 flex flex-wrap items-center gap-4">
            <img src="{{ route('profile.firma') }}?v={{ md5($user->firma) }}" alt="Mi firma"
                 class="h-24 max-w-xs rounded-lg bg-white object-contain p-2 ring-1 ring-gray-200">
            <form method="POST" action="{{ route('profile.firma.destroy') }}"
                  data-confirmar="¿Borrar su firma?"
                  data-confirmar-detalle="Las próximas actas saldrán sin firma. Las ya emitidas la conservan."
                  data-confirmar-boton="Sí, borrar" data-confirmar-tipo="peligro">
                @csrf
                @method('DELETE')
                <button type="submit" class="text-sm font-medium text-red-500 hover:text-red-700">Borrar firma</button>
            </form>
        </div>
        <p class="mt-4 text-sm font-medium text-gray-700">Cambiar firma</p>
    @endif

    <form method="POST" action="{{ route('profile.firma.store') }}" enctype="multipart/form-data" class="mt-3 space-y-3"
          x-data="firmaActa(@js(old('metodo', 'pantalla')))" @submit="enviar($event)">
        @csrf
        <input type="hidden" name="metodo" :value="metodo">
        <input type="hidden" name="firma" x-ref="firma">

        <div class="inline-grid grid-cols-2 gap-2 rounded-lg bg-gray-100 p-1 text-sm font-medium">
            <button type="button" @click="metodo = 'pantalla'; error = ''; $nextTick(() => prepararLienzo(true))"
                    :class="metodo === 'pantalla' ? 'bg-white text-indigo-700 shadow-sm' : 'text-gray-500'"
                    class="rounded-md px-3 py-1.5 transition">Dibujar</button>
            <button type="button" @click="metodo = 'foto'; error = ''"
                    :class="metodo === 'foto' ? 'bg-white text-indigo-700 shadow-sm' : 'text-gray-500'"
                    class="rounded-md px-3 py-1.5 transition">Subir imagen</button>
        </div>

        <div x-show="metodo === 'pantalla'">
            <div class="relative rounded-lg border-2 border-dashed border-gray-300 bg-white">
                <canvas x-ref="lienzo" class="block h-40 w-full touch-none"
                        @pointerdown.prevent="empezar($event)" @pointermove.prevent="mover($event)"
                        @pointerup="terminar()" @pointerleave="terminar()" @pointercancel="terminar()"></canvas>
                <span x-show="vacia" class="pointer-events-none absolute inset-0 flex items-center justify-center text-sm text-gray-400">Firme aquí con el mouse o con el dedo</span>
                <div class="pointer-events-none absolute inset-x-6 bottom-7 border-b border-gray-200"></div>
            </div>
            <div class="mt-1 flex justify-end">
                <button type="button" @click="limpiar()" class="text-sm font-medium text-gray-500 hover:text-gray-700">Borrar y volver a firmar</button>
            </div>
        </div>

        <div x-show="metodo === 'foto'" x-cloak>
            <p class="mb-2 text-sm text-gray-600">Firme en una hoja blanca, sáquele una foto o escanéela y súbala (JPG o PNG). Mejor si se ve solo la firma.</p>
            <input type="file" name="foto" x-ref="foto" accept="image/jpeg,image/png" :disabled="metodo !== 'foto'" @change="alElegirFoto($event)"
                   class="block text-sm text-gray-700 file:me-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium hover:file:bg-gray-200">
            <img x-show="vistaFoto" :src="vistaFoto" alt="Vista previa" class="mt-3 h-24 max-w-xs rounded-lg object-contain ring-1 ring-gray-200">
        </div>

        <x-input-error :messages="$errors->firma->get('firma')" />
        <x-input-error :messages="$errors->firma->get('foto')" />
        <p x-show="error" x-text="error" class="text-sm text-red-600"></p>

        <x-primary-button x-bind:disabled="enviando">{{ $user->firma ? 'Guardar nueva firma' : 'Guardar firma' }}</x-primary-button>
    </form>
</section>
