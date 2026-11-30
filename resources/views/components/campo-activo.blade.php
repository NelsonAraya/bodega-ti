@props(['valor' => true])

<label class="inline-flex items-center gap-2">
    <input type="checkbox" name="activo" value="1" @checked(old('activo', $valor))
           class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
    <span class="text-sm text-gray-700">Activo</span>
</label>
<p class="mt-1 text-xs text-gray-500">Los registros inactivos no aparecen para nuevas entradas o salidas, pero se conserva su historial.</p>
