{{-- Filtros Tipo (insumos / no insumos / todos / un tipo puntual) y Categoría agrupada por tipo.
     Variables: $tipoActual, $tiposCategoria, $categorias --}}
<div>
    <x-input-label value="Tipo" class="text-xs" />
    <x-select-input name="tipo">
        @foreach (\App\Models\TipoCategoria::FILTROS as $valor => $texto)
            <option value="{{ $valor }}" @selected((string) $tipoActual === $valor)>{{ $texto }}</option>
        @endforeach
        @if ($tiposCategoria->isNotEmpty())
            <optgroup label="Un tipo en particular">
                @foreach ($tiposCategoria as $t)
                    <option value="{{ $t->id }}" @selected((string) $tipoActual === (string) $t->id)>{{ $t->nombre }}</option>
                @endforeach
            </optgroup>
        @endif
    </x-select-input>
</div>
<div>
    <x-input-label value="Categoría" class="text-xs" />
    <x-select-input name="categoria_id">
        <option value="">Todas</option>
        @foreach ($categorias->groupBy(fn ($c) => $c->tipoCategoria?->nombre ?? 'Sin tipo') as $nombreTipo => $grupo)
            <optgroup label="{{ $nombreTipo }}">
                @foreach ($grupo as $c)
                    <option value="{{ $c->id }}" @selected(request('categoria_id') == $c->id)>{{ $c->nombre }}</option>
                @endforeach
            </optgroup>
        @endforeach
    </x-select-input>
</div>
