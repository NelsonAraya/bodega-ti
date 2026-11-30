{{-- Descarga lo que muestra la pantalla, con los mismos filtros, como planilla Excel (Paso 9) --}}
<a href="{{ request()->fullUrlWithQuery(['formato' => 'excel', 'page' => null]) }}"
   {{ $attributes->merge(['class' => 'inline-flex items-center gap-2 rounded-lg border border-green-200 bg-green-50 px-4 py-2 text-sm font-semibold text-green-700 shadow-xs transition hover:bg-green-100 hover:border-green-300 focus:outline-none focus:ring-4 focus:ring-green-100']) }}
   title="Descargar planilla Excel con los filtros aplicados">
    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v12m0 0l-4-4m4 4l4-4M4 20h16" />
    </svg>
    Exportar a Excel
</a>
