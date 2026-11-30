<?php

namespace App\Http\Controllers;

use App\Models\Departamento;
use App\Models\User;
use App\Rules\RutValido;
use App\Support\Rut;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Gestión de usuarios (Paso 10, solo administradores).
 * Los usuarios no se eliminan (tienen actas a su nombre): se desactivan.
 */
class UsuarioController extends Controller
{
    public function index(Request $request)
    {
        $usuarios = User::query()
            ->when($request->q, fn ($q, $b) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$b}%")->orWhere('email', 'like', "%{$b}%")))
            ->when($request->rol, fn ($q, $r) => $q->where('rol', $r))
            ->orderByDesc('activo')->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('usuarios.index', compact('usuarios'));
    }

    public function create()
    {
        return $this->formulario(new User(['rol' => 'bodeguero', 'activo' => true]));
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);

        $usuario = new User($datos);
        $usuario->forceFill([
            'rol' => $datos['rol'],
            'activo' => $request->boolean('activo'),
            'email_verified_at' => now(),
        ])->save();
        $this->guardarCentros($usuario, $datos);

        return redirect()->route('usuarios.index')
            ->with('success', "Usuario {$usuario->name} creado como {$usuario->rol_texto}. Entréguele su correo y la contraseña inicial; podrá cambiarla en Perfil.");
    }

    public function edit(User $usuario)
    {
        return $this->formulario($usuario);
    }

    public function update(Request $request, User $usuario)
    {
        $datos = $this->validar($request, $usuario);
        $activo = $request->boolean('activo');
        $esUnoMismo = $usuario->is($request->user());

        // Evita que el sistema quede sin administrador o que uno se bloquee a sí mismo
        if ($esUnoMismo && ($datos['rol'] !== 'admin' || ! $activo)) {
            return back()->withInput()->with('error', 'No puede quitarse el rol de administrador ni desactivar su propia cuenta. Pídaselo a otro administrador.');
        }
        if ($usuario->esAdmin() && $usuario->activo && ($datos['rol'] !== 'admin' || ! $activo)
            && User::where('rol', 'admin')->where('activo', true)->count() <= 1) {
            return back()->withInput()->with('error', 'Debe quedar al menos un administrador activo.');
        }

        $usuario->fill(collect($datos)->except(['password', 'rol'])->all());
        if (! empty($datos['password'])) {
            $usuario->password = $datos['password'];
        }
        $usuario->forceFill(['rol' => $datos['rol'], 'activo' => $activo])->save();
        $this->guardarCentros($usuario, $datos);

        return redirect()->route('usuarios.index')->with('success', "Usuario {$usuario->name} actualizado.");
    }

    private function formulario(User $usuario)
    {
        $asignados = $usuario->exists ? $usuario->centrosAutorizados()->pluck('departamentos.id')->all() : [];

        return view('usuarios.form', [
            'usuario' => $usuario,
            'asignados' => $asignados,
            // Centros activos más los que ya tenía asignados (aunque hoy estén inactivos)
            'centros' => Departamento::where(fn ($q) => $q->where('activo', true)->orWhereIn('id', $asignados))
                ->orderBy('nombre')->get(),
        ]);
    }

    /** Centros de costo autorizados: solo para el rol solicitante (si cambia de rol, se quitan). */
    private function guardarCentros(User $usuario, array $datos): void
    {
        $usuario->centrosAutorizados()->sync($datos['rol'] === 'solicitante' ? ($datos['centros'] ?? []) : []);
    }

    private function validar(Request $request, ?User $usuario = null): array
    {
        $request->merge(['rut' => Rut::limpiar($request->rut)]);

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($usuario)],
            'rut' => ['nullable', new RutValido, Rule::unique('users', 'rut')->ignore($usuario)],
            'cargo' => ['nullable', 'string', 'max:120'],
            'rol' => ['required', Rule::in(array_keys(User::ROLES))],
            'centros' => ['required_if:rol,solicitante', 'array'],
            'centros.*' => ['integer', Rule::exists('departamentos', 'id')],
            // Al crear es obligatoria; al editar, solo si se quiere cambiar
            'password' => [$usuario ? 'nullable' : 'required', 'confirmed', Password::defaults()],
        ], [
            'email.unique' => 'Ya existe un usuario con este correo.',
            'rut.unique' => 'Ya existe un usuario con este RUT.',
            'centros.required_if' => 'Marque al menos un centro de costo para el que pueda pedir.',
        ], [
            'name' => 'nombre',
            'email' => 'correo',
            'password' => 'contraseña',
        ]);
    }
}
