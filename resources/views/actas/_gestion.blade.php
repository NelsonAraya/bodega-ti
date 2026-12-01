{{--
    Gestión del acta (Paso 5): escaneo firmado y anulación.
    Parámetros: $acta (Entrada|Salida), $rutas ('entradas' | 'salidas'), $efectoAnulacion (texto)
--}}
@if ($acta->estaAnulada())
    <div class="rounded-lg border border-red-200 bg-red-50 p-6 text-sm text-red-800 shadow-sm">
        <h3 class="mb-2 text-base font-semibold">Acta anulada</h3>
        <dl class="space-y-1">
            <div><dt class="inline font-medium">Fecha de anulación:</dt> <dd class="inline">{{ $acta->anulada_at?->format('d-m-Y H:i') }}</dd></div>
            <div><dt class="inline font-medium">Anulada por:</dt> <dd class="inline">{{ $acta->anuladaPor?->name ?? '—' }}</dd></div>
            <div><dt class="inline font-medium">Motivo:</dt> <dd class="inline whitespace-pre-line">{{ $acta->motivo_anulacion }}</dd></div>
        </dl>
        <p class="mt-3 text-xs">El stock fue revertido y la anulación quedó registrada en el kardex. Los movimientos originales se conservan.</p>
        @if ($acta->archivo_firmado)
            <p class="mt-3">
                <a href="{{ route($rutas.'.firmada', $acta) }}" target="_blank" class="font-medium underline">Ver escaneo firmado</a>
            </p>
        @endif
    </div>
@elsecannot('operar')
    {{-- Rol consulta: solo ver el escaneo firmado, si existe --}}
    <div class="bg-white p-6 text-sm shadow-sm sm:rounded-lg">
        <h3 class="mb-1 text-base font-semibold text-gray-800">Acta firmada</h3>
        @if ($acta->archivo_firmado)
            <p class="text-gray-600">
                El escaneo firmado está cargado.
                <a href="{{ route($rutas.'.firmada', $acta) }}" target="_blank" class="font-medium text-indigo-600 hover:text-indigo-900">Ver escaneo</a>
            </p>
        @elseif ($acta->firma_metodo === 'pantalla')
            <p class="text-gray-600">Firmada con el dedo desde el celular; la firma aparece en el acta PDF.</p>
        @else
            <p class="text-gray-600">Aún no se ha cargado el escaneo firmado de esta acta.</p>
        @endif
    </div>
@else
    <div class="bg-white p-6 text-sm shadow-sm sm:rounded-lg">
        <div class="flex flex-wrap items-start justify-between gap-6">
            <div class="min-w-0 flex-1">
                <h3 class="mb-1 text-base font-semibold text-gray-800">Acta firmada</h3>

                @if ($acta->archivo_firmado)
                    <p class="mb-3 text-gray-600">
                        El escaneo firmado está cargado.
                        <a href="{{ route($rutas.'.firmada', $acta) }}" target="_blank" class="font-medium text-indigo-600 hover:text-indigo-900">Ver escaneo</a>
                        ·
                        <a href="{{ route($rutas.'.firmada', [$acta, 'descargar' => 1]) }}" class="font-medium text-indigo-600 hover:text-indigo-900">Descargar</a>
                    </p>
                @elseif ($acta->firma_metodo === 'pantalla')
                    <p class="mb-3 text-gray-600">Firmada con el dedo desde el celular; la firma aparece en el acta PDF. Si además tiene el acta en papel firmada, puede subir el escaneo.</p>
                @else
                    <p class="mb-3 text-gray-600">Imprima el acta, hágala firmar y suba aquí el escaneo para dejarla en estado <strong>Firmada</strong>.</p>
                @endif

                <form method="POST" action="{{ route($rutas.'.firmada.store', $acta) }}" enctype="multipart/form-data"
                      class="flex flex-wrap items-center gap-3">
                    @csrf
                    <input type="file" name="archivo" accept=".pdf,.jpg,.jpeg,.png" required
                           class="block text-sm text-gray-700 file:me-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium hover:file:bg-gray-200">
                    <x-primary-button>{{ $acta->archivo_firmado ? 'Reemplazar escaneo' : 'Subir acta firmada' }}</x-primary-button>
                </form>
                <p class="mt-1 text-xs text-gray-500">PDF, JPG o PNG, máximo 10 MB.</p>
                <x-input-error :messages="$errors->get('archivo')" class="mt-2" />
            </div>

            <div class="border-gray-200 sm:border-s sm:ps-6">
                <h3 class="mb-1 text-base font-semibold text-gray-800">Anular acta</h3>
                @can('anular', $acta)
                    <p class="mb-3 max-w-xs text-gray-600">Para corregir un error. {{ $efectoAnulacion }}</p>
                    @if ($acta->esDeMesAnterior())
                        <p class="mb-3 max-w-xs rounded-md bg-yellow-50 px-3 py-2 text-xs text-yellow-800 ring-1 ring-inset ring-yellow-200">
                            Esta acta es de {{ $acta->fecha->translatedFormat('F \d\e Y') }} (mes ya informado). Como administrador puede anularla;
                            la anulación quedará en el informe de {{ now()->translatedFormat('F') }} y el informe de {{ $acta->fecha->translatedFormat('F') }} no cambia.
                        </p>
                    @endif
                    <x-danger-button type="button" x-data x-on:click.prevent="$dispatch('open-modal', 'anular-acta')">Anular acta</x-danger-button>
                @else
                    <p class="max-w-xs text-gray-600">
                        Esta acta es de {{ $acta->fecha->translatedFormat('F \d\e Y') }}, un mes ya informado.
                        Solo un <strong>administrador</strong> puede anularla.
                    </p>
                @endcan
            </div>
        </div>
    </div>

    @can('anular', $acta)
    <x-modal name="anular-acta" :show="$errors->has('motivo_anulacion')" focusable>
        <form method="POST" action="{{ route($rutas.'.anular', $acta) }}" class="p-6">
            @csrf
            <h2 class="text-lg font-medium text-gray-900">¿Anular el acta {{ $acta->folio }}?</h2>
            <p class="mt-1 text-sm text-gray-600">
                {{ $efectoAnulacion }} Esta acción no se puede deshacer; el folio queda registrado como anulado.
            </p>
            @if ($acta->esDeMesAnterior())
                <p class="mt-2 text-sm text-yellow-800">
                    El acta es de {{ $acta->fecha->translatedFormat('F \d\e Y') }}: la anulación se registrará con fecha de hoy y aparecerá en el
                    informe mensual de {{ now()->translatedFormat('F') }}.
                </p>
            @endif

            <div class="mt-4">
                <x-input-label for="motivo_anulacion" value="Motivo de la anulación" />
                <x-textarea-input id="motivo_anulacion" name="motivo_anulacion" rows="3" maxlength="255" class="mt-1 block w-full" required>{{ old('motivo_anulacion') }}</x-textarea-input>
                <x-input-error :messages="$errors->get('motivo_anulacion')" class="mt-2" />
            </div>

            <div class="mt-6 flex flex-wrap justify-end gap-3">
                <x-secondary-button x-on:click="$dispatch('close')">Cancelar</x-secondary-button>
                <x-danger-button>Confirmar anulación</x-danger-button>
            </div>
        </form>
    </x-modal>
    @endcan
@endif
