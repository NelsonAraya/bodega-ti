{{-- Correo con el acta de entrega firmada (adjunta el PDF y, si la hay, la foto o escaneo firmado). --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Acta de entrega {{ $salida->folio }}</title>
</head>
<body style="margin:0; padding:24px; background:#f1f5f9; font-family: Arial, Helvetica, sans-serif; color:#1e293b;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px; margin:0 auto; background:#ffffff; border-radius:12px;">
        <tr>
            <td style="padding:28px 32px;">
                <p style="margin:0 0 4px; font-size:12px; text-transform:uppercase; letter-spacing:1px; color:#64748b;">
                    {{ config('bodega.unidad') }} · {{ config('bodega.sigla') }}
                </p>
                <h1 style="margin:0 0 20px; font-size:20px;">Acta de entrega {{ $salida->folio }}</h1>

                <p style="margin:0 0 16px; font-size:14px; line-height:1.5;">
                    Estimado(a) {{ $salida->recibido_por_nombre }}:<br>
                    Se adjunta el acta de entrega de insumos firmada.
                </p>

                <table role="presentation" cellpadding="0" cellspacing="0" style="font-size:14px; line-height:1.6; margin-bottom:16px;">
                    <tr><td style="color:#64748b; padding-right:12px;">Fecha de entrega:</td><td>{{ $salida->fecha->format('d-m-Y H:i') }} hrs.</td></tr>
                    <tr><td style="color:#64748b; padding-right:12px;">Centro de costo:</td><td>{{ $salida->departamento->nombre }}</td></tr>
                    @if ($salida->firmada_at)
                        <tr><td style="color:#64748b; padding-right:12px;">Firmada el:</td><td>{{ $salida->firmada_at->format('d-m-Y H:i') }} hrs.</td></tr>
                    @endif
                </table>

                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px; border-collapse:collapse;">
                    <tr>
                        <th align="left" style="padding:8px 0; border-bottom:1px solid #e2e8f0; color:#64748b; font-weight:normal;">Insumo</th>
                        <th align="right" style="padding:8px 0; border-bottom:1px solid #e2e8f0; color:#64748b; font-weight:normal;">Cantidad</th>
                    </tr>
                    @foreach ($salida->detalles as $detalle)
                        <tr>
                            <td style="padding:6px 0; border-bottom:1px solid #f1f5f9;">{{ $detalle->producto->nombre }}</td>
                            <td align="right" style="padding:6px 0; border-bottom:1px solid #f1f5f9;">{{ number_format($detalle->cantidad, 0, ',', '.') }} {{ $detalle->producto->unidad_medida }}</td>
                        </tr>
                    @endforeach
                </table>

                <p style="margin:24px 0 0; font-size:12px; color:#94a3b8; line-height:1.5;">
                    Este correo fue enviado automáticamente por el sistema de bodega de {{ config('bodega.sigla') }}. No responda a este mensaje;
                    ante cualquier consulta, contacte a la {{ config('bodega.unidad') }}.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
