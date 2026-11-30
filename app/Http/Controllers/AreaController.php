<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\EliminaConSeguridad;
use App\Models\Area;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Mantenedor de áreas: los departamentos eligen su área de esta lista. */
class AreaController extends Controller
{
    use EliminaConSeguridad;

    public function index(Request $request)
    {
        $areas = Area::query()
            ->withCount('departamentos')
            ->when($request->q, fn ($q, $buscar) => $q->where('nombre', 'like', "%{$buscar}%"))
            ->orderBy('nombre')
            ->paginate(15)
            ->withQueryString();

        return view('areas.index', compact('areas'));
    }

    public function create()
    {
        return view('areas.form', ['area' => new Area(['activo' => true])]);
    }

    public function store(Request $request)
    {
        Area::create($this->validar($request));

        return redirect()->route('areas.index')->with('success', 'Departamento creado correctamente.');
    }

    public function edit(Area $area)
    {
        return view('areas.form', compact('area'));
    }

    public function update(Request $request, Area $area)
    {
        $area->update($this->validar($request, $area));

        return redirect()->route('areas.index')->with('success', 'Departamento actualizado correctamente.');
    }

    public function destroy(Area $area)
    {
        return $this->eliminar($area, 'areas.index', 'el departamento');
    }

    private function validar(Request $request, ?Area $area = null): array
    {
        $request->merge(['nombre' => trim(preg_replace('/\s+/u', ' ', (string) $request->nombre))]);

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100', Rule::unique('areas')->ignore($area)],
            'descripcion' => ['nullable', 'string', 'max:255'],
        ], [
            'nombre.unique' => 'Ya existe un departamento con ese nombre.',
        ]);

        return $datos + ['activo' => $request->boolean('activo')];
    }
}
