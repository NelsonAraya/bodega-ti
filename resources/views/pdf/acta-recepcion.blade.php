@use('App\Support\Rut')
@php
    $hayPrecios = $entrada->detalles->whereNotNull('precio_unitario')->isNotEmpty();
    $recibe = $entrada->usuario;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Acta de Recepción {{ $entrada->folio }}</title>
    @include('pdf._estilos')
</head>
<body>
    @if ($entrada->estado === 'anulada')
        <div class="anulada">ANULADA</div>
    @endif

    <div class="pie">
        {{ config('bodega.sigla') }} · Acta de Recepción {{ $entrada->folio }} · Generada el {{ now()->format('d-m-Y H:i') }}
    </div>

    @include('pdf._encabezado', [
        'titulo' => 'ACTA DE RECEPCIÓN DE INSUMOS',
        'folio' => $entrada->folio,
        'fecha' => $entrada->fecha,
    ])

    @include('pdf._anulacion', ['acta' => $entrada])

    <div class="seccion">Antecedentes de la recepción</div>
    <table class="datos">
        <tr>
            <td class="k">Fecha y hora:</td>
            <td>{{ $entrada->fecha->format('d-m-Y H:i') }} hrs.</td>
            <td class="k">Documento:</td>
            <td>{{ $entrada->tipo_documento }}{{ $entrada->numero_documento ? ' N° '.$entrada->numero_documento : '' }}</td>
        </tr>
        <tr>
            <td class="k">Proveedor:</td>
            <td>{{ $entrada->proveedor?->razon_social ?? '—' }}</td>
            <td class="k">RUT proveedor:</td>
            <td>{{ $entrada->proveedor?->rut_formateado ?? '—' }}</td>
        </tr>
    </table>

    <p class="texto">
        En {{ config('bodega.ciudad') }}, con fecha {{ $entrada->fecha->translatedFormat('j \d\e F \d\e Y') }}, se deja constancia de la
        recepción en la Bodega de Insumos de {{ config('bodega.sigla') }} de los siguientes productos, los cuales se reciben
        conforme en cantidad y estado, salvo lo indicado en observaciones:
    </p>

    <div class="seccion">Detalle de productos recibidos</div>
    <table class="detalle{{ $entrada->detalles->count() > 15 ? ' compacta' : '' }}">
        <thead>
            <tr>
                <th class="c" style="width: 22px;">N°</th>
                <th style="width: 80px;">Código</th>
                <th>Descripción</th>
                <th style="width: 60px;">Unidad</th>
                <th class="r" style="width: 55px;">Cantidad</th>
                @if ($hayPrecios)
                    <th class="r" style="width: 70px;">Precio unit.</th>
                    <th class="r" style="width: 75px;">Subtotal</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($entrada->detalles as $i => $detalle)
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
                    @if ($hayPrecios)
                        <td class="r">{{ $detalle->precio_unitario !== null ? '$'.number_format($detalle->precio_unitario, 0, ',', '.') : '—' }}</td>
                        <td class="r">{{ $detalle->subtotal !== null ? '$'.number_format($detalle->subtotal, 0, ',', '.') : '—' }}</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" class="r">TOTAL UNIDADES</td>
                <td class="r">{{ number_format($entrada->total_unidades, 0, ',', '.') }}</td>
                @if ($hayPrecios)
                    <td></td>
                    <td class="r">${{ number_format($entrada->monto_total, 0, ',', '.') }}</td>
                @endif
            </tr>
        </tfoot>
    </table>

    {{-- Observaciones y firmas van siempre juntas: si no caben, pasan completas a la hoja siguiente --}}
    <div class="cierre">
    <div class="seccion">Observaciones</div>
    <div class="obs">{{ $entrada->observaciones ?: 'Sin observaciones.' }}</div>

    @php($firmaBodega = $entrada->firmaBodegaDataUri())
    <table class="firmas{{ $firmaBodega ? ' con-firma' : '' }}">
        @if ($firmaBodega)
            <tr>
                <td class="firma-img"></td>
                <td class="firma-img"><img src="{{ $firmaBodega }}"></td>
            </tr>
        @endif
        <tr>
            <td>
                <div class="linea">
                    <div class="rol">Entrega</div>
                    {{ $entrada->entregado_por_nombre }}<br>
                    RUT: {{ Rut::formatear($entrada->entregado_por_rut) ?: '______________' }}<br>
                    {{ $entrada->entregado_por_cargo ?: ($entrada->proveedor?->razon_social ?? '') }}
                </div>
            </td>
            <td>
                <div class="linea">
                    <div class="rol">Recibe conforme (Bodega)</div>
                    {{ $recibe->name }}<br>
                    RUT: {{ $recibe->rut_formateado ?: '______________' }}<br>
                    {{ $recibe->cargo ?: config('bodega.unidad') }}
                </div>
            </td>
        </tr>
    </table>
    </div>
</body>
</html>
