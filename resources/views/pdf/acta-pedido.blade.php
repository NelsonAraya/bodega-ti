@use('App\Support\Rut')
@php
    $aprobada = $solicitud->fueAprobada();
    $vigentes = $solicitud->salidas->reject(fn ($s) => $s->estaAnulada());
    $n = fn ($v) => number_format((int) $v, 0, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Solicitud {{ $solicitud->folio }}</title>
    @include('pdf._estilos')
</head>
<body>
    @if (in_array($solicitud->estado, ['rechazada', 'cancelada'], true))
        <div class="anulada">{{ mb_strtoupper($solicitud->estado_texto) }}</div>
    @endif

    <div class="pie">
        {{ config('bodega.sigla') }} · Solicitud de insumos {{ $solicitud->folio }} · Generada el {{ now()->format('d-m-Y H:i') }}
    </div>

    @include('pdf._encabezado', [
        'titulo' => 'SOLICITUD DE INSUMOS',
        'folio' => $solicitud->folio,
        'fecha' => $solicitud->fecha,
        'etiquetaFolio' => 'Solicitud N°',
    ])

    <div class="seccion">Antecedentes de la solicitud</div>
    <table class="datos">
        <tr>
            <td class="k">Fecha y hora:</td>
            <td>{{ $solicitud->fecha->format('d-m-Y H:i') }} hrs.</td>
            <td class="k">Estado:</td>
            <td><strong>{{ $solicitud->estado_texto }}</strong></td>
        </tr>
        <tr>
            <td class="k">Centro de costo:</td>
            <td>{{ $solicitud->departamento->nombre }}</td>
            <td class="k">Departamento:</td>
            <td>{{ $solicitud->departamento->area?->nombre ?: '—' }}</td>
        </tr>
        <tr>
            <td class="k">Solicita:</td>
            <td>{{ $solicitud->solicitante_nombre }}</td>
            <td class="k">Cargo:</td>
            <td>{{ $solicitud->solicitante_cargo ?: '—' }}</td>
        </tr>
        <tr>
            <td class="k">Medio:</td>
            <td>{{ $solicitud->medio_texto }}</td>
            <td class="k">{{ $solicitud->registradaPorBodega() ? 'Registrada por:' : '' }}</td>
            <td>{{ $solicitud->registradaPorBodega() ? $solicitud->usuario->name : '' }}</td>
        </tr>
    </table>

    <div class="seccion">Detalle de insumos solicitados</div>
    <table class="detalle{{ $solicitud->detalles->count() > 15 ? ' compacta' : '' }}">
        <thead>
            <tr>
                <th class="c" style="width: 22px;">N°</th>
                <th style="width: 80px;">Código</th>
                <th>Descripción</th>
                <th style="width: 70px;">Unidad</th>
                <th class="r" style="width: 60px;">Solicitado</th>
                @if ($aprobada)
                    <th class="r" style="width: 60px;">Aprobado</th>
                    <th class="r" style="width: 60px;">Entregado</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($solicitud->detalles as $i => $detalle)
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
                    <td class="r">{{ $n($detalle->cantidad_solicitada) }}</td>
                    @if ($aprobada)
                        <td class="r">{{ $n($detalle->cantidad_aprobada) }}</td>
                        <td class="r">{{ $n($detalle->cantidad_entregada) }}</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" class="r">TOTAL UNIDADES</td>
                <td class="r">{{ $n($solicitud->total_solicitado) }}</td>
                @if ($aprobada)
                    <td class="r">{{ $n($solicitud->total_aprobado) }}</td>
                    <td class="r">{{ $n($solicitud->total_entregado) }}</td>
                @endif
            </tr>
        </tfoot>
    </table>

    {{-- Observaciones y firmas van siempre juntas: si no caben, pasan completas a la hoja siguiente --}}
    <div class="cierre">
    <div class="seccion">Comentario del solicitante</div>
    <div class="obs">{{ $solicitud->comentario ?: 'Sin comentario.' }}</div>

    @if ($solicitud->revisada_at)
        <div class="seccion">Revisión de bodega</div>
        <table class="datos">
            <tr>
                <td class="k">Resultado:</td>
                <td>{{ $solicitud->estado_texto }} el {{ $solicitud->revisada_at->format('d-m-Y H:i') }}</td>
                <td class="k">Revisó:</td>
                <td>{{ $solicitud->revisadaPor?->name ?? '—' }}</td>
            </tr>
            @if ($solicitud->observacion_revision)
                <tr>
                    <td class="k">{{ $solicitud->estado === 'rechazada' ? 'Motivo:' : 'Observación:' }}</td>
                    <td colspan="3">{{ $solicitud->observacion_revision }}</td>
                </tr>
            @endif
            @if ($aprobada)
                <tr>
                    <td class="k">Actas de entrega:</td>
                    <td colspan="3">{{ $vigentes->isEmpty() ? 'Aún sin entregas.' : $vigentes->map(fn ($s) => $s->folio.' ('.$s->fecha->format('d-m-Y').')')->join(', ') }}</td>
                </tr>
            @endif
            @if ($solicitud->estado === 'cerrada')
                <tr>
                    <td class="k">Saldo cerrado:</td>
                    <td colspan="3">{{ $solicitud->saldo_cerrado_at->format('d-m-Y H:i') }} · {{ $solicitud->motivo_cierre_saldo }}</td>
                </tr>
            @endif
        </table>
    @endif

    <table class="firmas">
        <tr>
            <td>
                <div class="linea">
                    <div class="rol">Solicita</div>
                    {{ $solicitud->solicitante_nombre }}<br>
                    RUT: {{ Rut::formatear($solicitud->solicitante_rut) ?: '______________' }}<br>
                    {{ $solicitud->solicitante_cargo ? $solicitud->solicitante_cargo.' · ' : '' }}{{ $solicitud->departamento->nombre }}
                </div>
            </td>
            <td>
                <div class="linea">
                    <div class="rol">{{ $solicitud->revisada_at ? 'Revisa' : 'Recibe solicitud' }} ({{ config('bodega.unidad') }})</div>
                    @if ($solicitud->revisadaPor)
                        {{ $solicitud->revisadaPor->name }}<br>
                        RUT: {{ $solicitud->revisadaPor->rut_formateado ?: '______________' }}<br>
                        {{ $solicitud->revisadaPor->cargo ?: config('bodega.unidad') }}
                    @else
                        <br>RUT: ______________<br>{{ config('bodega.unidad') }}
                    @endif
                </div>
            </td>
        </tr>
    </table>
    </div>
</body>
</html>
