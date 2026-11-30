<div class="mb-6 flex flex-wrap gap-x-1 border-b border-gray-200">
    @foreach (['reportes.consumo' => 'Consumo', 'reportes.mensual' => 'Informe mensual', 'reportes.proyeccion' => 'Proyección de stock'] as $ruta => $texto)
        <a href="{{ route($ruta) }}"
           class="-mb-px whitespace-nowrap border-b-2 px-3 py-2 sm:px-4 text-sm font-medium {{ request()->routeIs($ruta) ? 'border-indigo-500 text-indigo-700' : 'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700' }}">
            {{ $texto }}
        </a>
    @endforeach
</div>
