@props(['estado'])

@php
    $estilos = [
        'pendiente_firma' => ['bg-yellow-50 text-yellow-700 ring-yellow-200', 'Pendiente de firma'],
        'firmada' => ['bg-green-50 text-green-700 ring-green-200', 'Firmada'],
        'anulada' => ['bg-red-50 text-red-700 ring-red-200', 'Anulada'],
    ];
    [$clase, $texto] = $estilos[$estado] ?? ['bg-gray-100 text-gray-600 ring-gray-200', $estado];
@endphp

<span {{ $attributes->merge(['class' => "inline-flex whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {$clase}"]) }}>{{ $texto }}</span>
