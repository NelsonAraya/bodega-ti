<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\EliminaConSeguridad;
use App\Models\Area;
use App\Models\Departamento;
use App\Support\Texto;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DepartamentoController extends Controller
{
    use EliminaConSeguridad;

    public function index(Request $request)
    {
        $departamentos = Departamento::query()
            ->withCount('receptores')
            ->when($request->q, fn ($q, $buscar) => $q->where(fn ($w) => $w
                ->where('nombre', 'like', "%{$buscar}%")
                ->orWhere('sigla', 'like', "%{$buscar}%")
                ->orWhere('responsable', 'like', "%{$buscar}%")))
            ->when($request->area_id, fn ($q, $area) => $q->where('area_id', $area))
            ->orderBy('nombre')
            ->paginate(15)
            ->withQueryString();

        return view('departamentos.index', ['departamentos' => $departamentos, 'areas' => Area::orderBy('nombre')->get()]);
    }

    public function create()
    {
        return view('departamentos.form', ['departamento' => new Departamento(['activo' => true]), 'areas' => $this->areasParaElegir()]);
    }

    public function store(Request $request)
    {
        Departamento::create($this->validar($request));

        return redirect()->route('departamentos.index')->with('success', 'Centro de costo creado correctamente.');
    }

    public function edit(Departamento $departamento)
    {
        return view('departamentos.form', ['departamento' => $departamento, 'areas' => $this->areasParaElegir($departamento)]);
    }

    public function update(Request $request, Departamento $departamento)
    {
        $departamento->update($this->validar($request, $departamento));

        return redirect()->route('departamentos.index')->with('success', 'Centro de costo actualizado correctamente.');
    }

    public function destroy(Departamento $departamento)
    {
        return $this->eliminar($departamento, 'departamentos.index', 'el centro de costo');
    }

    /** Áreas activas, más la actual del departamento si fue desactivada. */
    private function areasParaElegir(?Departamento $departamento = null)
    {
        return Area::query()
            ->where(fn ($q) => $q->where('activo', true)->when($departamento?->area_id, fn ($w, $actual) => $w->orWhere('id', $actual)))
            ->orderBy('nombre')
            ->get();
    }

    private function validar(Request $request, ?Departamento $departamento = null): array
    {
        // Nombre con mayúscula inicial en cada palabra y sigla en mayúsculas (antes de validar, para que
        // "finanzas" y "Finanzas" cuenten como el mismo departamento)
        $request->merge([
            'nombre' => Texto::nombrePropio($request->nombre),
            'sigla' => Texto::sigla($request->sigla),
        ]);

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:150', Rule::unique('departamentos')->ignore($departamento)],
            'sigla' => ['nullable', 'string', 'max:20'],
            // Solo departamentos (tabla areas) activos (o el que ya tenía el centro de costo, aunque se haya desactivado)
            'area_id' => ['nullable', 'integer', Rule::exists('areas', 'id')->where(fn ($q) => $q->where(fn ($w) => $w->where('activo', true)->when($departamento?->area_id, fn ($x, $actual) => $x->orWhere('id', $actual))))],
            'responsable' => ['nullable', 'string', 'max:150'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'direccion' => ['nullable', 'string', 'max:255'],
        ]);

        return $datos + ['activo' => $request->boolean('activo')];
    }
}
