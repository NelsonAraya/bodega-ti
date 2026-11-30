{{-- Fecha del acta: la registra el sistema al guardar (no se ingresa a mano). Muestra un reloj de referencia. --}}
<div x-data="{ ahora: new Date() }" x-init="setInterval(() => ahora = new Date(), 1000)"
     class="mt-1 flex items-center gap-2 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-600">
    <svg class="h-4 w-4 shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z" />
    </svg>
    <span>
        <span class="font-medium text-gray-800" x-text="ahora.toLocaleDateString('es-CL') + ' ' + ahora.toLocaleTimeString('es-CL', { hour: '2-digit', minute: '2-digit' })">{{ now()->format('d-m-Y H:i') }}</span>
        <span class="block text-xs text-gray-400">Se registra automáticamente al guardar</span>
    </span>
</div>
