<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\EliminaConSeguridad;
use App\Models\Categoria;
use App\Models\TipoCategoria;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoriaController extends Controller
{
    use EliminaConSeguridad;

    public function index(Request $request)
    {
        $categorias = Categoria::query()
            ->withCount('productos')
            ->when($request->q, fn ($q, $buscar) => $q->where('nombre', 'like', "%{$buscar}%"))
            ->when($request->tipo_categoria_id, fn ($q, $id) => $q->where('tipo_categoria_id', $id))
            ->orderBy('nombre')
            ->paginate(15)
            ->withQueryString();

        return view('categorias.index', [
            'categorias' => $categorias,
            'tipos' => TipoCategoria::orderByDesc('cuenta_como_insumo')->orderBy('nombre')->get(),
        ]);
    }

    public function create()
    {
        return view('categorias.form', [
            'categoria' => new Categoria(['activo' => true]),
            'tipos' => $this->tiposDisponibles(),
        ]);
    }

    public function store(Request $request)
    {
        Categoria::create($this->validar($request));

        return redirect()->route('categorias.index')->with('success', 'Categoría creada correctamente.');
    }

    public function edit(Categoria $categoria)
    {
        return view('categorias.form', [
            'categoria' => $categoria,
            'tipos' => $this->tiposDisponibles($categoria),
        ]);
    }

    public function update(Request $request, Categoria $categoria)
    {
        $datos = $this->validar($request, $categoria);

        // Cambiar el tipo de una categoría con movimientos movería sus productos de sección en informes ya emitidos
        if ((int) $datos['tipo_categoria_id'] !== (int) $categoria->tipo_categoria_id && $categoria->tieneMovimientos()) {
            return back()->withInput()->withErrors([
                'tipo_categoria_id' => 'No se puede cambiar el tipo: la categoría tiene productos con movimientos y cambiaría los informes ya emitidos.',
            ]);
        }

        $categoria->update($datos);

        return redirect()->route('categorias.index')->with('success', 'Categoría actualizada correctamente.');
    }

    public function destroy(Categoria $categoria)
    {
        return $this->eliminar($categoria, 'categorias.index', 'la categoría');
    }

    /** Tipos activos (y el que ya tenía la categoría, aunque esté inactivo). */
    private function tiposDisponibles(?Categoria $categoria = null)
    {
        return TipoCategoria::where('activo', true)
            ->when($categoria?->tipo_categoria_id, fn ($q, $id) => $q->orWhere('id', $id))
            ->orderByDesc('cuenta_como_insumo')->orderBy('nombre')->get();
    }

    private function validar(Request $request, ?Categoria $categoria = null): array
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100', Rule::unique('categorias')->ignore($categoria)],
            'tipo_categoria_id' => ['required', 'integer', Rule::exists('tipos_categoria', 'id')->where(
                fn ($q) => $q->where('activo', true)->when($categoria?->tipo_categoria_id, fn ($q, $id) => $q->orWhere('id', $id))
            )],
            'descripcion' => ['nullable', 'string', 'max:255'],
        ], [], ['tipo_categoria_id' => 'tipo']);

        return $datos + ['activo' => $request->boolean('activo')];
    }
}
