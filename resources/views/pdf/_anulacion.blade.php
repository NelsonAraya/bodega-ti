{{-- Recuadro con los datos de anulación (solo si el acta está anulada). Parámetro: $acta --}}
@if ($acta->estado === 'anulada')
    <div class="anulacion-box">
        <div class="titulo">Acta anulada</div>
        <table class="datos">
            <tr>
                <td class="k">Fecha de anulación:</td>
                <td>{{ $acta->anulada_at?->format('d-m-Y H:i') }} hrs.</td>
                <td class="k">Anulada por:</td>
                <td>{{ $acta->anuladaPor?->name ?? '—' }}</td>
            </tr>
            <tr>
                <td class="k">Motivo:</td>
                <td colspan="3">{{ $acta->motivo_anulacion }}</td>
            </tr>
        </table>
        <div class="nota">Esta acta no tiene validez. El stock asociado fue revertido y la anulación quedó registrada en el kardex.</div>
    </div>
@endif
