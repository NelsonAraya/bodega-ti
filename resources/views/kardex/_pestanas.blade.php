<div class="mb-6 flex gap-2 border-b border-gray-200">
    @foreach (['kardex.productos' => 'Por producto', 'kardex.departamentos' => 'Por centro de costo'] as $ruta => $texto)
        <a href="{{ route($ruta) }}"
           class="-mb-px border-b-2 px-4 py-2 text-sm font-medium {{ request()->routeIs($ruta) ? 'border-indigo-500 text-indigo-700' : 'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700' }}">
            {{ $texto }}
        </a>
    @endforeach
</div>
