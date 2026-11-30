<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Paso 10: el registro público está cerrado; los usuarios los crea un administrador.
 */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_pantalla_de_registro_ya_no_existe(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_no_se_puede_registrar_un_usuario_desde_afuera(): void
    {
        $this->post('/register', [
            'name' => 'Intruso',
            'email' => 'intruso@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->assertGuest();
        $this->assertSame(0, User::where('email', 'intruso@example.com')->count());
    }

    public function test_el_login_no_ofrece_registrarse(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('/register');
    }
}
