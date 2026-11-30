<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\EliminaConSeguridad;
use App\Models\Categoria;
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
            ->orderBy('nombre')
            ->paginate(15)
            ->withQueryString();

        return view('categorias.index', compact('categorias'));
    }

    public function create()
    {
        return view('categorias.form', ['categoria' => new Categoria(['activo' => true])]);
    }

    public function store(Request $request)
    {
        Categoria::create($this->validar($request));

        return redirect()->route('categorias.index')->with('success', 'Categoría creada correctamente.');
    }

    public function edit(Categoria $categoria)
    {
        return view('categorias.form', compact('categoria'));
    }

    public function update(Request $request, Categoria $categoria)
    {
        $categoria->update($this->validar($request, $categoria));

        return redirect()->route('categorias.index')->with('success', 'Categoría actualizada correctamente.');
    }

    public function destroy(Categoria $categoria)
    {
        return $this->eliminar($categoria, 'categorias.index', 'la categoría');
    }

    private function validar(Request $request, ?Categoria $categoria = null): array
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100', Rule::unique('categorias')->ignore($categoria)],
            'descripcion' => ['nullable', 'string', 'max:255'],
        ]);

        return $datos + ['activo' => $request->boolean('activo')];
    }
}
