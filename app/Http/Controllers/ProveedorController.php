<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\EliminaConSeguridad;
use App\Models\Proveedor;
use App\Rules\RutValido;
use App\Support\Rut;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProveedorController extends Controller
{
    use EliminaConSeguridad;

    public function index(Request $request)
    {
        $proveedores = Proveedor::query()
            ->when($request->q, function ($q, $buscar) {
                $rut = Rut::limpiar($buscar) ?? $buscar;
                $q->where(fn ($w) => $w
                    ->where('razon_social', 'like', "%{$buscar}%")
                    ->orWhere('rut', 'like', "%{$rut}%")
                    ->orWhere('contacto', 'like', "%{$buscar}%"));
            })
            ->orderBy('razon_social')
            ->paginate(15)
            ->withQueryString();

        return view('proveedores.index', compact('proveedores'));
    }

    public function create()
    {
        return view('proveedores.form', ['proveedor' => new Proveedor(['activo' => true])]);
    }

    public function store(Request $request)
    {
        Proveedor::create($this->validar($request));

        return redirect()->route('proveedores.index')->with('success', 'Proveedor creado correctamente.');
    }

    public function edit(Proveedor $proveedor)
    {
        return view('proveedores.form', compact('proveedor'));
    }

    public function update(Request $request, Proveedor $proveedor)
    {
        $proveedor->update($this->validar($request, $proveedor));

        return redirect()->route('proveedores.index')->with('success', 'Proveedor actualizado correctamente.');
    }

    public function destroy(Proveedor $proveedor)
    {
        return $this->eliminar($proveedor, 'proveedores.index', 'el proveedor');
    }

    private function validar(Request $request, ?Proveedor $proveedor = null): array
    {
        $request->merge(['rut' => Rut::limpiar($request->rut)]);

        $datos = $request->validate([
            'rut' => ['nullable', new RutValido, Rule::unique('proveedores')->ignore($proveedor)],
            'razon_social' => ['required', 'string', 'max:200'],
            'contacto' => ['nullable', 'string', 'max:150'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'direccion' => ['nullable', 'string', 'max:255'],
        ]);

        return $datos + ['activo' => $request->boolean('activo')];
    }
}
