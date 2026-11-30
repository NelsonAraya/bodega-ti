<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Rules\RutValido;
use App\Support\Rut;
use App\Support\Texto;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Crea un usuario administrador. Es la única forma de crear el primer usuario en una instalación nueva,
 * porque el registro público está cerrado (los demás usuarios los crea el administrador desde el sistema).
 *
 *   php artisan bodega:crear-admin                       (pregunta los datos)
 *   php artisan bodega:crear-admin --nombre="Ana Pérez" --email=ana@institucion.cl --password=...   (sin preguntas)
 */
class CrearAdmin extends Command
{
    protected $signature = 'bodega:crear-admin
                            {--nombre= : Nombre completo}
                            {--email= : Correo (se usa para iniciar sesión)}
                            {--rut= : RUT (opcional, aparece en las actas)}
                            {--cargo= : Cargo (opcional, aparece en las actas)}
                            {--password= : Contraseña (mínimo 10 caracteres, con letras y números)}';

    protected $description = 'Crea un usuario administrador (para la primera instalación o si se pierde el acceso)';

    public function handle(): int
    {
        $interactivo = ! $this->option('email') && $this->input->isInteractive();

        if ($interactivo) {
            $this->info('Creación de usuario administrador · Bodega TI');
            if (User::where('rol', 'admin')->exists()
                && ! confirm('Ya existe al menos un administrador. ¿Crear otro?', default: false)) {
                return self::SUCCESS;
            }
        }

        $datos = [
            'nombre' => $this->option('nombre') ?? ($interactivo ? text('Nombre completo', required: true) : null),
            'email' => $this->option('email') ?? ($interactivo ? text('Correo (para iniciar sesión)', required: true) : null),
            'rut' => $this->option('rut') ?? ($interactivo ? text('RUT (opcional)', placeholder: '12.345.678-9') : null),
            'cargo' => $this->option('cargo') ?? ($interactivo ? text('Cargo (opcional)', placeholder: 'Encargado de Informática') : null),
            'password' => $this->option('password') ?? ($interactivo ? password('Contraseña (mínimo 10 caracteres, con letras y números)', required: true) : null),
        ];
        if ($interactivo) {
            $datos['password_confirmation'] = password('Repita la contraseña', required: true);
        } else {
            $datos['password_confirmation'] = $datos['password'];
        }

        $datos['rut'] = Rut::limpiar($datos['rut'] ?: null);
        $datos['email'] = mb_strtolower(trim((string) $datos['email']));

        $validador = Validator::make($datos, [
            'nombre' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'rut' => ['nullable', new RutValido, Rule::unique('users', 'rut')],
            'cargo' => ['nullable', 'string', 'max:120'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            'email.unique' => 'Ya existe un usuario con ese correo.',
            'rut.unique' => 'Ya existe un usuario con ese RUT.',
        ], ['nombre' => 'nombre', 'email' => 'correo', 'password' => 'contraseña']);

        if ($validador->fails()) {
            foreach ($validador->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $usuario = new User([
            'name' => Texto::nombrePersona($datos['nombre']),
            'email' => $datos['email'],
            'rut' => $datos['rut'],
            'cargo' => $datos['cargo'] ?: null,
            'password' => $datos['password'],
        ]);
        $usuario->forceFill(['rol' => 'admin', 'activo' => true, 'email_verified_at' => now()])->save();

        $this->info("Administrador creado: {$usuario->name} <{$usuario->email}>. Ya puede iniciar sesión.");

        return self::SUCCESS;
    }
}
