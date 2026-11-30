{{-- Logo de la institución: archivo indicado en config('bodega.logo') dentro de public/ (por defecto img/logos/logo.png) --}}
@if (file_exists(public_path(config('bodega.logo'))))
    <img src="{{ asset(config('bodega.logo')) }}" alt="{{ config('bodega.sigla') }}" {{ $attributes->merge(['class' => 'object-contain']) }}>
@else
    <span {{ $attributes->merge(['class' => 'inline-flex items-center font-bold text-gray-700']) }}>{{ config('bodega.sigla') }}</span>
@endif
