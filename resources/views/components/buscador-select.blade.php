{{--
    Lista desplegable con buscador.
    Uso: <x-buscador-select name="departamento_id" :opciones="[['id' => 1, 'texto' => 'Finanzas', 'detalle' => 'Administración Central', 'claves' => 'FIN']]"
                            :valor="old('departamento_id')" placeholder="— Seleccione —" x-model="departamentoId" />
    Para conectarlo con el x-data del formulario se agrega x-model (el valor elegido va en un campo oculto `name`).
    Dentro de un x-for (filas que se agregan), el nombre del campo se da como expresión JS con `name-js`:
        <x-buscador-select name-js="`items[${i}][producto_id]`" :opciones="..." x-model="item.producto_id" />
    Al elegir una opción dispara el evento `elegido` (escuchar con @elegido="...").
--}}
@props(['name' => null, 'nameJs' => null, 'opciones', 'valor' => '', 'placeholder' => '— Seleccione —', 'buscarPlaceholder' => 'Escriba para buscar...', 'id' => null])

@php($id = $id ?? $name)
<div x-data="buscadorSelect(@js($opciones), @js((string) $valor))" x-modelable="valor" {{ $attributes->merge(['class' => 'relative']) }}
     @click.outside="cerrar()" @keydown.escape.prevent.stop="cerrar(); $refs.boton.focus()">
    @if ($nameJs)
        <input type="hidden" :name="{{ $nameJs }}" :value="valor">
    @else
        <input type="hidden" name="{{ $name }}" :value="valor">
    @endif

    {{-- Campo cerrado: muestra lo elegido --}}
    <button type="button" @if ($id) id="{{ $id }}" @endif x-ref="boton" @click="abierto ? cerrar() : abrir()"
            @keydown.arrow-down.prevent="abrir()" @keydown.arrow-up.prevent="abrir()"
            @keydown.enter.prevent="abrir()"
            aria-haspopup="listbox" :aria-expanded="abierto"
            class="flex w-full items-center justify-between gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-start shadow-xs transition focus:border-indigo-400 focus:outline-none focus:ring-4 focus:ring-indigo-100"
            :class="abierto && 'border-indigo-400 ring-4 ring-indigo-100'">
        <span class="min-w-0 truncate" :class="seleccionada ? 'text-gray-900' : 'text-gray-400'">
            <span x-text="seleccionada ? seleccionada.texto : @js($placeholder)"></span>
            <span x-show="seleccionada?.detalle" class="ms-1 text-sm text-gray-400" x-text="seleccionada ? '· ' + seleccionada.detalle : ''"></span>
        </span>
        <svg class="h-4 w-4 shrink-0 text-gray-400 transition" :class="abierto && 'rotate-180'" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
        </svg>
    </button>

    {{-- Panel con buscador --}}
    <div x-show="abierto" x-cloak x-transition.opacity.duration.100ms
         class="absolute z-30 mt-2 w-full overflow-hidden rounded-lg bg-white shadow-lg">
        <div class="border-b border-gray-100 p-2">
            <div class="relative">
                <svg class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M11 18a7 7 0 100-14 7 7 0 000 14z" />
                </svg>
                <input type="text" x-ref="buscar" x-model="q" @input="activo = 0" autocomplete="off"
                       @keydown.arrow-down.prevent="mover(1)" @keydown.arrow-up.prevent="mover(-1)"
                       @keydown.enter.prevent="confirmar()" @keydown.tab="cerrar()"
                       placeholder="{{ $buscarPlaceholder }}"
                       class="block w-full rounded-md border-gray-200 py-2 ps-9 text-sm placeholder:text-gray-400 focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100">
            </div>
        </div>

        <ul x-ref="lista" role="listbox" class="max-h-72 overflow-y-auto p-1">
            <template x-for="(opcion, i) in filtradas" :key="opcion.id">
                <li role="option" :data-indice="i" :aria-selected="opcion.id === valor"
                    @click="elegir(opcion)" @mouseenter="activo = i"
                    class="flex cursor-pointer items-center justify-between gap-3 rounded-md px-3 py-2 text-sm"
                    :class="i === activo ? 'bg-indigo-50 text-indigo-800' : 'text-gray-700'">
                    <span class="min-w-0">
                        <span class="block truncate font-medium" x-html="resaltar(opcion.texto)"></span>
                        <span x-show="opcion.detalle" class="block truncate text-xs text-gray-400" x-html="resaltar(opcion.detalle ?? '')"></span>
                    </span>
                    <svg x-show="opcion.id === valor" class="h-4 w-4 shrink-0 text-indigo-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                    </svg>
                </li>
            </template>
            <li x-show="!filtradas.length" class="px-3 py-6 text-center text-sm text-gray-400">
                No se encontró «<span x-text="q"></span>».
            </li>
        </ul>
        <div class="border-t border-gray-100 px-3 py-1.5 text-[11px] text-gray-400">
            <span x-text="filtradas.length"></span> de <span x-text="opciones.length"></span> · ↑ ↓ para moverse, Enter para elegir, Esc para cerrar
        </div>
    </div>
</div>
