@props(['producto'])

@if ($producto->agotado)
    <span {{ $attributes->merge(['class' => 'inline-flex whitespace-nowrap rounded-full bg-red-600 px-2 py-0.5 text-xs font-medium text-white']) }}>Agotado</span>
@elseif ($producto->bajo_stock)
    <span {{ $attributes->merge(['class' => 'inline-flex whitespace-nowrap rounded-full bg-orange-100 px-2 py-0.5 text-xs font-medium text-orange-800']) }}>
        {{ $producto->stock_actual < $producto->stock_minimo ? 'Bajo mínimo' : 'En el mínimo' }}
    </span>
@endif
