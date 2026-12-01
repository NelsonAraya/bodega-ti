{{--
    Firma desde el celular con código QR (2026-12-01).
    - Firmada desde el celular: muestra quién, cuándo, cómo (y la firma hecha con el dedo).
    - Pendiente (bodega): muestra el QR para que quien recibe lo escanee, o el botón para generar uno nuevo.
      Mientras el QR está vigente, la pantalla consulta el estado cada 5 segundos y se actualiza sola al firmar.
--}}
@use('App\Support\Rut')
@use('App\Support\Qr')

@if ($salida->firma_metodo)
    <div class="rounded-lg border border-green-200 bg-green-50 p-6 text-sm text-green-900 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-6">
            <div class="min-w-0 flex-1">
                <h3 class="mb-2 text-base font-semibold">Firmada desde el celular</h3>
                <dl class="space-y-1">
                    <div><dt class="inline font-medium">Firmó:</dt> <dd class="inline">{{ $salida->recibido_por_nombre }} · RUT {{ Rut::formatear($salida->firma_rut) }}</dd></div>
                    <div><dt class="inline font-medium">Fecha:</dt> <dd class="inline">{{ $salida->firmada_at?->format('d-m-Y H:i') }}</dd></div>
                    <div><dt class="inline font-medium">Forma:</dt> <dd class="inline">{{ \App\Models\Salida::METODOS_FIRMA[$salida->firma_metodo] ?? $salida->firma_metodo }}</dd></div>
                    <div><dt class="inline font-medium">Conexión (IP):</dt> <dd class="inline font-mono text-xs">{{ $salida->firma_ip }}</dd></div>
                </dl>
                @if ($salida->firma_metodo === 'pantalla')
                    <p class="mt-3 text-xs">La firma aparece en el acta PDF, en el espacio «Recibe conforme».</p>
                @endif
            </div>
            @if ($firma = $salida->firmaImagenDataUri())
                <img src="{{ $firma }}" alt="Firma de {{ $salida->recibido_por_nombre }}" class="h-28 max-w-xs rounded-md bg-white object-contain p-2 ring-1 ring-green-200">
            @endif
        </div>
    </div>
@elseif ($salida->estado === 'pendiente_firma')
    @can('operar')
        <div class="bg-white p-6 text-sm shadow-sm sm:rounded-lg"
             @if ($salida->qrVigente())
                 x-data="{ revisar() { fetch(@js(route('salidas.estado', $salida)), { headers: { Accept: 'application/json' } })
                     .then(r => r.ok ? r.json() : null).then(d => { if (d && d.estado !== 'pendiente_firma') location.reload() }).catch(() => {}) } }"
                 x-init="setInterval(() => revisar(), 5000)"
             @endif>
            <h3 class="mb-1 text-base font-semibold text-gray-800">Firmar desde el celular</h3>

            @if (! $salida->admiteFirmaQr())
                <p class="text-gray-600">
                    Esta acta no se puede firmar con código QR porque quien recibe (<strong>{{ $salida->recibido_por_nombre }}</strong>) no tiene RUT registrado,
                    y el RUT es lo que se le pide para confirmar que es la persona que recibe. Imprima el acta y suba el escaneo firmado.
                </p>
            @elseif ($salida->qrVigente())
                <div class="flex flex-wrap items-center gap-6">
                    <img src="{{ Qr::dataUri($salida->urlFirma(), 360) }}" alt="Código QR para firmar el acta {{ $salida->folio }}"
                         class="h-44 w-44 rounded-lg ring-1 ring-gray-200">
                    <div class="min-w-0 flex-1 space-y-2 text-gray-600">
                        <p>
                            Pida a <strong class="text-gray-800">{{ $salida->recibido_por_nombre }}</strong> que escanee este código con la cámara de su celular.
                            Deberá ingresar su RUT y firmar con el dedo o sacar una foto del acta firmada.
                        </p>
                        <p>El mismo código va impreso en el acta PDF. Vence el <strong>{{ $salida->firma_qr_expira_at->format('d-m-Y \a \l\a\s H:i') }}</strong> y sirve una sola vez.</p>
                        <p class="flex items-center gap-2 text-xs text-gray-400">
                            <span class="relative flex h-2 w-2"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-indigo-400 opacity-75"></span><span class="relative inline-flex h-2 w-2 rounded-full bg-indigo-500"></span></span>
                            Esperando la firma: esta pantalla se actualizará sola.
                        </p>
                        <form method="POST" action="{{ route('salidas.firma-qr', $salida) }}"
                              data-confirmar="¿Generar un código QR nuevo?"
                              data-confirmar-detalle="El código actual (también el impreso en el acta) dejará de servir."
                              data-confirmar-boton="Sí, generar">
                            @csrf
                            <button type="submit" class="text-sm font-medium text-indigo-600 hover:text-indigo-900">Generar un código nuevo</button>
                        </form>
                    </div>
                </div>
            @else
                <p class="mb-3 text-gray-600">
                    {{ $salida->firma_qr_expira_at ? 'El código QR de esta acta venció el '.$salida->firma_qr_expira_at->format('d-m-Y H:i').'.' : 'Esta acta aún no tiene código QR.' }}
                    Genere uno para que {{ $salida->recibido_por_nombre }} firme desde su celular
                    (dura {{ config('bodega.firma_qr_horas') }} horas). Si ya imprimió el acta, vuelva a imprimirla para que salga el código nuevo.
                </p>
                <form method="POST" action="{{ route('salidas.firma-qr', $salida) }}">
                    @csrf
                    <x-primary-button>Generar código QR</x-primary-button>
                </form>
            @endif
        </div>
    @endcan
@endif
