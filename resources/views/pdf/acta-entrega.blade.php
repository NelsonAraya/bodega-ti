@use('App\Support\Rut')
@php
    $entrega = $salida->usuario;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Acta de Entrega {{ $salida->folio }}</title>
    @include('pdf._estilos')
</head>
<body>
    @if ($salida->estado === 'anulada')
        <div class="anulada">ANULADA</div>
    @endif

    <div class="pie">
        {{ config('bodega.sigla') }} · Acta de Entrega {{ $salida->folio }} · Generada el {{ now()->format('d-m-Y H:i') }}
    </div>

    @include('pdf._encabezado', [
        'titulo' => 'ACTA DE ENTREGA DE INSUMOS',
        'folio' => $salida->folio,
        'fecha' => $salida->fecha,
    ])

    @include('pdf._anulacion', ['acta' => $salida])

    <div class="seccion">Antecedentes de la entrega</div>
    <table class="datos">
        <tr>
            <td class="k">Fecha y hora:</td>
            <td>{{ $salida->fecha->format('d-m-Y H:i') }} hrs.</td>
            <td class="k">{{ $salida->solicitud ? 'Según solicitud:' : 'N° solicitud:' }}</td>
            <td>{{ $salida->solicitud?->folio ?? ($salida->numero_solicitud ?: '—') }}</td>
        </tr>
        <tr>
            <td class="k">Centro de costo:</td>
            <td>{{ $salida->departamento->nombre }}</td>
            <td class="k">Departamento:</td>
            <td>{{ $salida->departamento->area?->nombre ?: '—' }}</td>
        </tr>
        <tr>
            <td class="k">Recibe:</td>
            <td>{{ $salida->recibido_por_nombre }}</td>
            <td class="k">Cargo:</td>
            <td>{{ $salida->recibido_por_cargo ?: '—' }}</td>
        </tr>
        @if ($salida->motivo)
            <tr>
                <td class="k">Motivo:</td>
                <td colspan="3">{{ $salida->motivo }}</td>
            </tr>
        @endif
    </table>

    <p class="texto">
        En {{ config('bodega.ciudad') }}, con fecha {{ $salida->fecha->translatedFormat('j \d\e F \d\e Y') }}, la {{ config('bodega.unidad') }}
        de {{ config('bodega.sigla') }} hace entrega a <strong>{{ $salida->recibido_por_nombre }}</strong>,
        del centro de costo <strong>{{ $salida->departamento->nombre }}</strong>, de los siguientes insumos,
        quien los recibe conforme en cantidad y estado:
    </p>

    <div class="seccion">Detalle de insumos entregados</div>
    <table class="detalle{{ $salida->detalles->count() > 15 ? ' compacta' : '' }}">
        <thead>
            <tr>
                <th class="c" style="width: 22px;">N°</th>
                <th style="width: 80px;">Código</th>
                <th>Descripción</th>
                <th style="width: 70px;">Unidad</th>
                <th class="r" style="width: 60px;">Cantidad</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($salida->detalles as $i => $detalle)
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td>{{ $detalle->producto->codigo }}</td>
                    <td>
                        {{ $detalle->producto->nombre }}
                        @if ($detalle->producto->modelo)
                            <span style="color:#6b7280;">({{ collect([$detalle->producto->marca, $detalle->producto->modelo, $detalle->producto->color])->filter()->join(' ') }})</span>
                        @endif
                    </td>
                    <td>{{ $detalle->producto->unidad_medida }}</td>
                    <td class="r">{{ number_format($detalle->cantidad, 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" class="r">TOTAL UNIDADES</td>
                <td class="r">{{ number_format($salida->total_unidades, 0, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>

    {{-- Observaciones y firmas van siempre juntas: si no caben, pasan completas a la hoja siguiente --}}
    <div class="cierre">
    <div class="seccion">Observaciones</div>
    <div class="obs">{{ $salida->observaciones ?: 'Sin observaciones.' }}</div>

    @php
        // Firma con el dedo desde el celular (si la hay) y QR para firmar (si está pendiente y vigente)
        $firma = $salida->firmaImagenDataUri();
        $firmaBodega = $salida->firmaBodegaDataUri();
        $qr = $salida->qrVigente() ? \App\Support\Qr::dataUri($salida->urlFirma(), 400) : null;
    @endphp
    <table class="firmas{{ $firma || $firmaBodega ? ' con-firma' : '' }}">
        @if ($firma || $firmaBodega)
            <tr>
                <td class="firma-img">@if ($firmaBodega)<img src="{{ $firmaBodega }}">@endif</td>
                <td class="firma-img">@if ($firma)<img src="{{ $firma }}">@endif</td>
            </tr>
        @endif
        <tr>
            <td>
                <div class="linea">
                    <div class="rol">Entrega ({{ config('bodega.unidad') }})</div>
                    {{ $entrega->name }}<br>
                    RUT: {{ $entrega->rut_formateado ?: '______________' }}<br>
                    {{ $entrega->cargo ?: config('bodega.unidad') }}
                </div>
            </td>
            <td>
                <div class="linea">
                    <div class="rol">Recibe conforme</div>
                    {{ $salida->recibido_por_nombre }}<br>
                    RUT: {{ Rut::formatear($salida->recibido_por_rut) ?: '______________' }}<br>
                    {{ $salida->recibido_por_cargo ? $salida->recibido_por_cargo.' · ' : '' }}{{ $salida->departamento->nombre }}
                    @if ($salida->firma_metodo === 'pantalla')
                        <div class="firma-electronica">Firmado electrónicamente desde celular el {{ $salida->firmada_at?->format('d-m-Y H:i') }} hrs., con verificación de RUT.</div>
                    @endif
                    @if ($salida->firma_representacion)
                        <div class="firma-electronica">Firmó en su representación: {{ $salida->firma_nombre }}, RUT {{ Rut::formatear($salida->firma_rut) }}.</div>
                    @endif
                </div>
            </td>
        </tr>
    </table>

    @if ($qr)
        <table class="qr-firma">
            <tr>
                <td style="width: 123px;"><img src="{{ $qr }}"></td>
                <td>
                    <strong>¿Prefiere firmar desde su celular?</strong><br>
                    Escanee este código con la cámara, ingrese su RUT y firme con el dedo o envíe una foto de esta acta firmada.<br>
                    Válido hasta el {{ $salida->firma_qr_expira_at->format('d-m-Y H:i') }} hrs. · Sirve una sola vez.
                </td>
            </tr>
        </table>
    @endif
    </div>
</body>
</html>
