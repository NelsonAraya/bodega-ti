@props(['editar', 'eliminar', 'nombre' => 'este registro', 'kardex' => null])

<div class="flex items-center justify-end gap-1 text-sm font-medium">
    @if ($kardex)
        <a href="{{ $kardex }}" class="rounded-md px-2 py-1 text-gray-500 transition hover:bg-gray-100 hover:text-gray-800">Kardex</a>
    @endif
    @can('operar')
    <a href="{{ $editar }}" class="rounded-md px-2 py-1 text-indigo-600 transition hover:bg-indigo-50 hover:text-indigo-800">Editar</a>
    <form method="POST" action="{{ $eliminar }}"
          data-confirmar="¿Eliminar {{ $nombre }}?"
          data-confirmar-detalle="Esta acción no se puede deshacer."
          data-confirmar-boton="Sí, eliminar"
          data-confirmar-tipo="peligro">
        @csrf
        @method('DELETE')
        <button type="submit" class="rounded-md px-2 py-1 text-red-500 transition hover:bg-red-50 hover:text-red-700">Eliminar</button>
    </form>
    @endcan
</div>
