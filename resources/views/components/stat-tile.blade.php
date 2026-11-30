@props(['etiqueta', 'valor', 'nota' => null, 'href' => null])

@php($tag = $href ? 'a' : 'div')
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'block rounded-lg bg-white p-5 shadow-sm'.($href ? ' transition hover:-translate-y-0.5 hover:shadow-md' : '')]) }}>
    <div class="text-sm font-medium text-gray-500">{{ $etiqueta }}</div>
    <div class="mt-2 text-3xl font-bold tracking-tight text-gray-800">{{ $valor }}</div>
    @if ($nota)
        <div class="mt-2 text-xs text-gray-400">{{ $nota }}</div>
    @endif
</{{ $tag }}>
