<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\EliminaConSeguridad;
use App\Models\Departamento;
use App\Models\Receptor;
use App\Rules\RutValido;
use App\Support\Rut;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReceptorController extends Controller
{
    use EliminaConSeguridad;

    public function index(Request $request)
    {
        $receptores = Receptor::query()
            ->with('departamento')
            ->when($request->q, function ($q, $buscar) {
                $rut = Rut::limpiar($buscar) ?? $buscar;
                $q->where(fn ($w) => $w
                    ->where('nombre', 'like', "%{$buscar}%")
                    ->orWhere('rut', 'like', "%{$rut}%")
                    ->orWhere('cargo', 'like', "%{$buscar}%"));
            })
            ->when($request->departamento_id, fn ($q, $id) => $q->where('departamento_id', $id))
            ->orderBy('nombre')
            ->paginate(15)
            ->withQueryString();

        $departamentos = Departamento::orderBy('nombre')->get();

        return view('receptores.index', compact('receptores', 'departamentos'));
    }

    public function create()
    {
        return view('receptores.form', [
            'receptor' => new Receptor(['activo' => true]),
            'departamentos' => Departamento::activos()->orderBy('nombre')->get(),
        ]);
    }

    public function store(Request $request)
    {
        Receptor::create($this->validar($request));

        return redirect()->route('receptores.index')->with('success', 'Receptor creado correctamente.');
    }

    public function edit(Receptor $receptor)
    {
        return view('receptores.form', [
            'receptor' => $receptor,
            'departamentos' => Departamento::where('activo', true)
                ->orWhere('id', $receptor->departamento_id)
                ->orderBy('nombre')->get(),
        ]);
    }

    public function update(Request $request, Receptor $receptor)
    {
        $receptor->update($this->validar($request, $receptor));

        return redirect()->route('receptores.index')->with('success', 'Receptor actualizado correctamente.');
    }

    public function destroy(Receptor $receptor)
    {
        return $this->eliminar($receptor, 'receptores.index', 'el receptor');
    }

    private function validar(Request $request, ?Receptor $receptor = null): array
    {
        $request->merge(['rut' => Rut::limpiar($request->rut)]);

        $datos = $request->validate([
            'rut' => ['nullable', new RutValido, Rule::unique('receptores')->ignore($receptor)],
            'nombre' => ['required', 'string', 'max:150'],
            'cargo' => ['nullable', 'string', 'max:120'],
            'departamento_id' => ['required', 'exists:departamentos,id'],
            'email' => ['nullable', 'email', 'max:150'],
            'telefono' => ['nullable', 'string', 'max:30'],
        ]);

        return $datos + ['activo' => $request->boolean('activo')];
    }
}
