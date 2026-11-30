{{-- Encabezado común de actas e informes. Variables: $titulo, $folio, $fecha y opcional $etiquetaFolio --}}
@php
    $logoDataUri = function (string $ruta) {
        $archivo = public_path($ruta);
        return is_file($archivo) ? 'data:image/png;base64,'.base64_encode(file_get_contents($archivo)) : null;
    };
    $logo = $logoDataUri(config('bodega.logo'));
    $logo2 = $logoDataUri(config('bodega.logo_secundario'));
@endphp

<table class="encabezado">
    <tr>
        <td style="width: 80px;">
            @if ($logo)<img src="{{ $logo }}" class="logo">@endif
        </td>
        <td>
            <div class="institucion">{{ config('bodega.institucion') }}</div>
            <div class="unidad">{{ config('bodega.unidad') }} · Bodega de insumos</div>
        </td>
        @if ($logo2)
            <td style="width: 80px; text-align: right;"><img src="{{ $logo2 }}" class="logo"></td>
        @endif
        <td style="width: 150px;">
            <div class="folio-box">
                <div class="label">{{ $etiquetaFolio ?? 'Acta N°' }}</div>
                <div class="folio">{{ $folio }}</div>
                <div class="label">{{ $fecha->format('d-m-Y') }}</div>
            </div>
        </td>
    </tr>
</table>

<h1>{{ $titulo }}</h1>
