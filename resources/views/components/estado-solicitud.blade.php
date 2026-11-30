@props(['estado'])

@php
    $clase = [
        'pendiente' => 'bg-yellow-50 text-yellow-700 ring-yellow-200',
        'aprobada' => 'bg-blue-50 text-blue-700 ring-blue-200',
        'parcial' => 'bg-indigo-50 text-indigo-700 ring-indigo-200',
        'entregada' => 'bg-green-50 text-green-700 ring-green-200',
        'cerrada' => 'bg-gray-100 text-gray-700 ring-gray-300',
        'rechazada' => 'bg-red-50 text-red-700 ring-red-200',
        'cancelada' => 'bg-gray-100 text-gray-600 ring-gray-200',
    ][$estado] ?? 'bg-gray-100 text-gray-600 ring-gray-200';
@endphp

<span {{ $attributes->merge(['class' => "inline-flex whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {$clase}"]) }}>{{ \App\Models\Solicitud::ESTADOS[$estado] ?? $estado }}</span>
