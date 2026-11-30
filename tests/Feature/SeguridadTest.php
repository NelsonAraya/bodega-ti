<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Mejoras de seguridad antes de publicar el sistema en la web (2026-11-30). */
class SeguridadTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_existe_recuperacion_de_contrasena(): void
    {
        $this->get('/forgot-password')->assertNotFound();
        $this->post('/forgot-password', ['email' => 'alguien@institucion.cl'])->assertNotFound();
        $this->get('/reset-password/token-cualquiera')->assertNotFound();
        $this->post('/reset-password', [])->assertNotFound();

        $this->get('/login')->assertOk()->assertSee('Contacte al administrador');
    }

    public function test_contrasena_debe_tener_10_caracteres_con_letras_y_numeros(): void
    {
        $admin = User::factory()->admin()->create();
        $crear = fn (string $clave) => $this->actingAs($admin)->post(route('usuarios.store'), [
            'name' => 'Usuario Nuevo', 'email' => uniqid().'@institucion.cl', 'rol' => 'consulta',
            'password' => $clave, 'password_confirmation' => $clave,
        ]);

        $crear('corta12')->assertSessionHasErrors('password');      // menos de 10
        $crear('solo-letras-aqui')->assertSessionHasErrors('password'); // sin números
        $crear('1234567890')->assertSessionHasErrors('password');   // sin letras
        $crear('clave-segura-2026')->assertSessionHasNoErrors();
    }

    public function test_cambio_de_contrasena_en_perfil_exige_la_regla(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->from('/profile')->put('/password', [
            'current_password' => 'password', 'password' => 'abc', 'password_confirmation' => 'abc',
        ])->assertSessionHasErrorsIn('updatePassword', 'password');
    }

    public function test_respuestas_llevan_cabeceras_de_seguridad(): void
    {
        $this->get('/login')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy')
            ->assertHeaderMissing('Strict-Transport-Security'); // sin HTTPS no se envía

        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');

        // También en pantallas internas y en una ruta inexistente
        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->get('/no-existe')->assertNotFound()->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
