<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\EliminaConSeguridad;
use App\Models\Categoria;
use App\Models\Producto;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductoController extends Controller
{
    use EliminaConSeguridad;

    public function index(Request $request)
    {
        $productos = Producto::query()
            ->with('categoria')
            ->when($request->q, fn ($q, $buscar) => $q->where(fn ($w) => $w
                ->where('nombre', 'like', "%{$buscar}%")
                ->orWhere('codigo', 'like', "%{$buscar}%")
                ->orWhere('modelo', 'like', "%{$buscar}%")
                ->orWhere('impresora_compatible', 'like', "%{$buscar}%")))
            ->when($request->categoria_id, fn ($q, $id) => $q->where('categoria_id', $id))
            ->when($request->boolean('bajo_stock'), fn ($q) => $q->enAlerta())
            ->orderBy('nombre')
            ->paginate(15)
            ->withQueryString();

        $categorias = Categoria::orderBy('nombre')->get();

        return view('productos.index', compact('productos', 'categorias'));
    }

    public function create()
    {
        return view('productos.form', [
            'producto' => new Producto(['activo' => true, 'unidad_medida' => 'Unidad', 'stock_minimo' => 0]),
            'categorias' => Categoria::activos()->orderBy('nombre')->get(),
        ]);
    }

    public function store(Request $request)
    {
        Producto::create($this->validar($request));

        return redirect()->route('productos.index')
            ->with('success', 'Producto creado correctamente. El stock se carga mediante una Entrada a bodega.');
    }

    public function edit(Producto $producto)
    {
        return view('productos.form', [
            'producto' => $producto,
            'categorias' => Categoria::where('activo', true)
                ->orWhere('id', $producto->categoria_id)
                ->orderBy('nombre')->get(),
        ]);
    }

    public function update(Request $request, Producto $producto)
    {
        $datos = $this->validar($request, $producto);

        // Pasar un producto con movimientos a una categoría de otro tipo cambiaría informes ya emitidos
        $nueva = Categoria::find($datos['categoria_id']);
        if ((int) $nueva->tipo_categoria_id !== (int) $producto->categoria?->tipo_categoria_id && $producto->movimientos()->exists()) {
            return back()->withInput()->withErrors([
                'categoria_id' => 'El producto tiene movimientos: solo puede pasar a otra categoría del tipo «'
                    .($producto->categoria?->tipoCategoria?->nombre ?? 'sin tipo').'».',
            ]);
        }

        $producto->update($datos);

        return redirect()->route('productos.index')->with('success', 'Producto actualizado correctamente.');
    }

    public function destroy(Producto $producto)
    {
        if ($producto->stock_actual != 0) {
            return back()->with('error', 'No se puede eliminar un producto con stock. Puede desactivarlo en su lugar.');
        }

        return $this->eliminar($producto, 'productos.index', 'el producto');
    }

    private function validar(Request $request, ?Producto $producto = null): array
    {
        $datos = $request->validate([
            'codigo' => ['nullable', 'string', 'max:30', Rule::unique('productos')->ignore($producto)],
            'nombre' => ['required', 'string', 'max:150'],
            'categoria_id' => ['required', 'exists:categorias,id'],
            'unidad_medida' => ['required', Rule::in(Producto::UNIDADES)],
            'marca' => ['nullable', 'string', 'max:80'],
            'modelo' => ['nullable', 'string', 'max:80'],
            'color' => ['nullable', 'string', 'max:30'],
            'impresora_compatible' => ['nullable', 'string', 'max:255'],
            'stock_minimo' => ['required', 'integer', 'min:0'],
            'precio_referencia' => ['nullable', 'numeric', 'min:0'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($producto && blank($datos['codigo'])) {
            unset($datos['codigo']); // conservar el código existente
        }

        return $datos + ['activo' => $request->boolean('activo')];
    }
}
