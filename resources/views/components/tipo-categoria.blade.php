@props(['tipo'])
{{-- Insignia: si el tipo cuenta como insumo o se informa aparte --}}
@if ($tipo?->cuenta_como_insumo ?? true)
    <span {{ $attributes->merge(['class' => 'inline-flex rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-medium text-indigo-700 ring-1 ring-inset ring-indigo-200']) }}>Consumo de insumos</span>
@else
    <span {{ $attributes->merge(['class' => 'inline-flex rounded-full bg-yellow-50 px-2.5 py-0.5 text-xs font-medium text-yellow-700 ring-1 ring-inset ring-yellow-200']) }}>Se informa aparte</span>
@endif
