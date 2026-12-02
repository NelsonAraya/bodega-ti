<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\EliminaConSeguridad;
use App\Models\TipoCategoria;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Mantenedor de tipos de categoría (Insumos, Computadores, Telefonía…).
 * «Cuenta como insumo» decide si sus productos suman en el consumo de insumos o se informan aparte.
 */
class TipoCategoriaController extends Controller
{
    use EliminaConSeguridad;

    public function index(Request $request)
    {
        $tipos = TipoCategoria::query()
            ->withCount('categorias')
            ->when($request->q, fn ($q, $buscar) => $q->where('nombre', 'like', "%{$buscar}%"))
            ->orderByDesc('cuenta_como_insumo')
            ->orderBy('nombre')
            ->paginate(15)
            ->withQueryString();

        return view('tipos-categoria.index', compact('tipos'));
    }

    public function create()
    {
        return view('tipos-categoria.form', ['tipo' => new TipoCategoria(['activo' => true, 'cuenta_como_insumo' => false])]);
    }

    public function store(Request $request)
    {
        TipoCategoria::create($this->validar($request));

        return redirect()->route('tipos-categoria.index')->with('success', 'Tipo de categoría creado correctamente.');
    }

    public function edit(TipoCategoria $tipo)
    {
        return view('tipos-categoria.form', compact('tipo'));
    }

    public function update(Request $request, TipoCategoria $tipo)
    {
        $datos = $this->validar($request, $tipo);

        // Cambiar si cuenta como insumo movería productos con historial entre secciones de informes ya emitidos
        if ($datos['cuenta_como_insumo'] !== $tipo->cuenta_como_insumo && $tipo->tieneMovimientos()) {
            return back()->withInput()->withErrors([
                'cuenta_como_insumo' => 'No se puede cambiar: el tipo tiene productos con movimientos y cambiaría los informes ya emitidos.',
            ]);
        }

        $tipo->update($datos);

        return redirect()->route('tipos-categoria.index')->with('success', 'Tipo de categoría actualizado correctamente.');
    }

    public function destroy(TipoCategoria $tipo)
    {
        return $this->eliminar($tipo, 'tipos-categoria.index', 'el tipo de categoría');
    }

    private function validar(Request $request, ?TipoCategoria $tipo = null): array
    {
        $request->merge(['nombre' => trim(preg_replace('/\s+/u', ' ', (string) $request->nombre))]);

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100', Rule::unique('tipos_categoria')->ignore($tipo)],
            'descripcion' => ['nullable', 'string', 'max:255'],
        ], [
            'nombre.unique' => 'Ya existe un tipo de categoría con ese nombre.',
        ]);

        return $datos + [
            'cuenta_como_insumo' => $request->boolean('cuenta_como_insumo'),
            'activo' => $request->boolean('activo'),
        ];
    }
}
