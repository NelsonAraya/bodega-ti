@props(['tipo'])

@php
    $estilos = [
        'entrada' => ['bg-green-100 text-green-800', 'Entrada'],
        'salida' => ['bg-blue-100 text-blue-800', 'Salida'],
        'anulacion' => ['bg-red-100 text-red-800', 'Anulación'],
        'ajuste' => ['bg-yellow-100 text-yellow-800', 'Ajuste'],
    ];
    [$clase, $texto] = $estilos[$tipo] ?? ['bg-gray-100 text-gray-700', $tipo];
@endphp

<span {{ $attributes->merge(['class' => "inline-flex whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium {$clase}"]) }}>{{ $texto }}</span>
