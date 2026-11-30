<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Categoria;
use App\Models\Departamento;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Instalación desde cero: la base queda limpia y lo único que se crea es el administrador.
 */
class InstalacionTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_instalacion_parte_sin_datos(): void
    {
        $this->seed(); // DatabaseSeeder, el que corre "php artisan migrate --seed"

        $this->assertSame(0, Categoria::count());
        $this->assertSame(0, Producto::count());
        $this->assertSame(0, Area::count());          // Departamentos
        $this->assertSame(0, Departamento::count());  // Centros de costo
        $this->assertSame(0, User::count());

        // El login avisa cómo crear el primer usuario
        $this->get('/login')->assertOk()->assertSee('php artisan bodega:crear-admin');
    }

    public function test_crear_admin_sin_preguntas(): void
    {
        $this->artisan('bodega:crear-admin', [
            '--nombre' => 'juan PÉREZ', '--email' => 'Admin@Institucion.cl', '--rut' => '12.345.678-5',
            '--cargo' => 'Encargado de Informática', '--password' => 'clave-segura-123',
        ])->expectsOutputToContain('Administrador creado')->assertSuccessful();

        $admin = User::sole();
        $this->assertSame(['Juan Pérez', 'admin@institucion.cl', '12345678-5', 'admin', true],
            [$admin->name, $admin->email, $admin->rut, $admin->rol, $admin->activo]);
        $this->assertNotNull($admin->email_verified_at);

        // Puede entrar y administrar usuarios; el aviso del login ya no aparece
        $this->get('/login')->assertDontSee('bodega:crear-admin');
        $this->post('/login', ['email' => 'admin@institucion.cl', 'password' => 'clave-segura-123'])->assertRedirect(route('dashboard', absolute: false));
        $this->get(route('usuarios.index'))->assertOk();
    }

    public function test_crear_admin_valida_los_datos(): void
    {
        $this->artisan('bodega:crear-admin', ['--nombre' => 'Ana', '--email' => 'no-es-correo', '--password' => '123'])
            ->assertFailed();
        $this->artisan('bodega:crear-admin', ['--nombre' => 'Ana', '--email' => 'ana@institucion.cl', '--rut' => '12.345.678-0', '--password' => 'clave-segura-123'])
            ->assertFailed();
        $this->assertSame(0, User::count());

        User::factory()->create(['email' => 'ana@institucion.cl']);
        $this->artisan('bodega:crear-admin', ['--nombre' => 'Ana', '--email' => 'ana@institucion.cl', '--password' => 'clave-segura-123'])
            ->expectsOutputToContain('Ya existe un usuario con ese correo')->assertFailed();
    }

    public function test_crear_admin_preguntando_los_datos(): void
    {
        $this->artisan('bodega:crear-admin')
            ->expectsQuestion('Nombre completo', 'Paula Vega')
            ->expectsQuestion('Correo (para iniciar sesión)', 'paula@institucion.cl')
            ->expectsQuestion('RUT (opcional)', '')
            ->expectsQuestion('Cargo (opcional)', '')
            ->expectsQuestion('Contraseña (mínimo 10 caracteres, con letras y números)', 'clave-segura-123')
            ->expectsQuestion('Repita la contraseña', 'clave-segura-123')
            ->assertSuccessful();

        $this->assertTrue(User::where('email', 'paula@institucion.cl')->where('rol', 'admin')->exists());
    }
}
