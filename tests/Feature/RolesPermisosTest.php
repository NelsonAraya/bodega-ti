<?php

namespace Tests\Feature;

use App\Models\Departamento;
use App\Models\Entrada;
use App\Models\Producto;
use App\Models\Receptor;
use App\Models\Salida;
use App\Models\User;
use App\Services\InventarioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Paso 10: roles (admin, bodeguero, consulta), gestión de usuarios y bloqueo de usuarios inactivos.
 */
class RolesPermisosTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Entrada $entrada;
    private Salida $salida;
    private Producto $carta;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(\Database\Seeders\CatalogoInicialSeeder::class);
        $this->admin = User::factory()->admin()->create(['name' => 'Ana Admin']);

        $this->carta = Producto::where('codigo', 'PAP-CARTA')->first();
        $s = app(InventarioService::class);
        $this->entrada = $s->registrarEntrada(['fecha' => now()->subDay(), 'tipo_documento' => 'Factura', 'entregado_por_nombre' => 'Pedro Soto'],
            [['producto_id' => $this->carta->id, 'cantidad' => 50, 'precio_unitario' => null]], $this->admin);
        $depto = Departamento::where('nombre', 'Finanzas')->first();
        $receptor = Receptor::create(['nombre' => 'María González', 'departamento_id' => $depto->id]);
        $this->salida = $s->registrarSalida(['fecha' => now()->subHour(), 'departamento_id' => $depto->id, 'receptor_id' => $receptor->id,
            'recibido_por_nombre' => 'María González'], [['producto_id' => $this->carta->id, 'cantidad' => 5]], $this->admin);
    }

    /** Pantallas de solo lectura que todos los roles deben poder ver. */
    private function pantallasDeLectura(): array
    {
        return [
            route('dashboard'), route('entradas.index'), route('entradas.show', $this->entrada), route('entradas.acta', $this->entrada),
            route('salidas.index'), route('salidas.show', $this->salida), route('salidas.acta', $this->salida),
            route('kardex.productos'), route('kardex.departamentos'), route('alertas.stock'), route('profile.edit'),
            route('salidas.index', ['formato' => 'excel']),
        ];
    }

    /** Reportes y mantenedores: solo el administrador. */
    private function pantallasDeAdministrador(): array
    {
        return [
            route('reportes.consumo'), route('reportes.proyeccion'), route('reportes.mensual'),
            route('reportes.mensual', ['formato' => 'pdf']), route('reportes.consumo', ['formato' => 'excel']),
            route('productos.index'), route('productos.create'), route('categorias.index'), route('tipos-categoria.index'), route('areas.index'),
            route('departamentos.index'), route('receptores.index'), route('proveedores.index'), route('proveedores.create'),
            route('usuarios.index'),
        ];
    }

    public function test_reportes_y_mantenedores_solo_para_administrador(): void
    {
        foreach ([User::factory()->create(), User::factory()->consulta()->create()] as $usuario) {
            $this->actingAs($usuario);
            foreach ($this->pantallasDeAdministrador() as $url) {
                $this->get($url)->assertForbidden();
            }
            $this->get(route('dashboard'))->assertOk()
                ->assertDontSee(route('reportes.consumo'))->assertDontSee(route('productos.index'))->assertDontSee('Mantenedores');
        }

        $this->actingAs($this->admin);
        foreach ($this->pantallasDeAdministrador() as $url) {
            $this->get($url)->assertOk();
        }
        $this->get(route('dashboard'))->assertSee(route('reportes.consumo'))->assertSee(route('productos.index'))->assertSee('Mantenedores');
    }

    public function test_consulta_puede_ver_todo_pero_no_modificar_nada(): void
    {
        $consulta = User::factory()->consulta()->create();
        $this->actingAs($consulta);

        foreach ($this->pantallasDeLectura() as $url) {
            $this->get($url)->assertOk();
        }

        // Pantallas y acciones que modifican: prohibidas
        foreach ([route('entradas.create'), route('salidas.create'), route('productos.create'),
            route('productos.edit', $this->carta), route('usuarios.index')] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('salidas.anular', $this->salida), ['motivo_anulacion' => 'Prueba de permisos'])->assertForbidden();
        $this->post(route('entradas.firmada.store', $this->entrada), ['archivo' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertForbidden();
        $this->post(route('entradas.store'), [])->assertForbidden();
        $this->put(route('productos.update', $this->carta), ['nombre' => 'Hackeado'])->assertForbidden();
        $this->delete(route('productos.destroy', $this->carta))->assertForbidden();

        $this->assertSame('pendiente_firma', $this->salida->fresh()->estado);
        $this->assertNotSame('Hackeado', $this->carta->fresh()->nombre);

        // Los botones no aparecen
        $this->get(route('entradas.index'))->assertDontSee('+ Nueva entrada');
        $this->get(route('salidas.show', $this->salida))->assertDontSee('Anular acta')->assertDontSee('Subir acta firmada')
            ->assertSee('Aún no se ha cargado el escaneo firmado');
        $this->get(route('dashboard'))->assertDontSee(route('usuarios.index'))->assertSee('Consulta');
    }

    public function test_bodeguero_registra_y_anula_pero_no_administra(): void
    {
        $this->actingAs(User::factory()->create()); // rol por defecto: bodeguero

        $this->get(route('entradas.create'))->assertOk();
        $this->get(route('salidas.create'))->assertOk();
        $this->get(route('entradas.create'))->assertDontSee(route('proveedores.create'));
        $this->get(route('entradas.index'))->assertSee('+ Nueva entrada');
        $this->get(route('salidas.show', $this->salida))->assertSee('Anular acta');

        $this->post(route('salidas.anular', $this->salida), ['motivo_anulacion' => 'Entrega duplicada por error'])->assertSessionHas('success');
        $this->assertSame('anulada', $this->salida->fresh()->estado);

        $this->get(route('usuarios.index'))->assertForbidden();
        $this->get(route('dashboard'))->assertDontSee(route('usuarios.index'));
    }

    public function test_admin_crea_usuarios_con_rol(): void
    {
        $this->actingAs($this->admin);

        $this->get(route('dashboard'))->assertSee(route('usuarios.index'));
        $this->get(route('usuarios.index'))->assertOk()->assertSee('Ana Admin')->assertSee('Qué puede hacer cada rol');
        $this->get(route('usuarios.create'))->assertOk();

        $this->post(route('usuarios.store'), [
            'name' => 'Pedro Jefatura',
            'email' => 'pedro@institucion.cl',
            'rut' => '12.345.678-5',
            'cargo' => 'Jefe de Finanzas',
            'rol' => 'consulta',
            'password' => 'clave-segura-1',
            'password_confirmation' => 'clave-segura-1',
            'activo' => '1',
        ])->assertRedirect(route('usuarios.index'))->assertSessionHas('success');

        $nuevo = User::where('email', 'pedro@institucion.cl')->first();
        $this->assertSame('consulta', $nuevo->rol);
        $this->assertTrue($nuevo->activo);
        $this->assertSame('12345678-5', $nuevo->rut);
        $this->assertNotNull($nuevo->email_verified_at);

        // El nuevo usuario puede ingresar con su contraseña inicial
        auth()->logout();
        $this->post('/login', ['email' => 'pedro@institucion.cl', 'password' => 'clave-segura-1'])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($nuevo);
    }

    public function test_validaciones_al_crear_usuario(): void
    {
        $this->actingAs($this->admin);

        $this->post(route('usuarios.store'), [
            'name' => '', 'email' => $this->admin->email, 'rut' => '12.345.678-9', 'rol' => 'superusuario',
            'password' => '123', 'password_confirmation' => '456',
        ])->assertSessionHasErrors(['name', 'email', 'rut', 'rol', 'password']);
    }

    public function test_admin_cambia_rol_desactiva_y_cambia_contrasena(): void
    {
        $this->actingAs($this->admin);
        $bodeguero = User::factory()->create(['name' => 'Bruno Bodega']);

        // Cambiar rol y desactivar, sin tocar la contraseña
        $claveAnterior = $bodeguero->password;
        $this->put(route('usuarios.update', $bodeguero), [
            'name' => 'Bruno Bodega', 'email' => $bodeguero->email, 'rol' => 'consulta', 'password' => '', 'password_confirmation' => '',
        ])->assertSessionHas('success');

        $bodeguero->refresh();
        $this->assertSame('consulta', $bodeguero->rol);
        $this->assertFalse($bodeguero->activo); // casilla "activo" no enviada
        $this->assertSame($claveAnterior, $bodeguero->password);

        // Cambiar contraseña
        $this->put(route('usuarios.update', $bodeguero), [
            'name' => 'Bruno Bodega', 'email' => $bodeguero->email, 'rol' => 'consulta', 'activo' => '1',
            'password' => 'nueva-clave-99', 'password_confirmation' => 'nueva-clave-99',
        ])->assertSessionHas('success');
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('nueva-clave-99', $bodeguero->fresh()->password));
    }

    public function test_admin_no_puede_bloquearse_ni_dejar_el_sistema_sin_administrador(): void
    {
        $this->actingAs($this->admin);
        $datos = ['name' => 'Ana Admin', 'email' => $this->admin->email];

        $this->put(route('usuarios.update', $this->admin), $datos + ['rol' => 'bodeguero', 'activo' => '1'])->assertSessionHas('error');
        $this->put(route('usuarios.update', $this->admin), $datos + ['rol' => 'admin'])->assertSessionHas('error'); // desactivarse
        $this->assertSame('admin', $this->admin->fresh()->rol);
        $this->assertTrue($this->admin->fresh()->activo);

        // Con otro administrador activo, sí se puede degradar a uno de los dos
        $otro = User::factory()->admin()->create();
        $this->put(route('usuarios.update', $otro), ['name' => $otro->name, 'email' => $otro->email, 'rol' => 'bodeguero', 'activo' => '1'])
            ->assertSessionHas('success');
        $this->assertSame('bodeguero', $otro->fresh()->rol);
    }

    public function test_usuario_inactivo_no_puede_ingresar_y_su_sesion_se_cierra(): void
    {
        $inactivo = User::factory()->inactivo()->create(['email' => 'ex@institucion.cl']);

        $this->post('/login', ['email' => 'ex@institucion.cl', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Su cuenta está desactivada. Contacte al administrador del sistema.']);
        $this->assertGuest();

        // Si lo desactivan con la sesión abierta, en la siguiente acción vuelve al login
        $activo = User::factory()->create();
        $this->actingAs($activo)->get(route('dashboard'))->assertOk();
        $activo->forceFill(['activo' => false])->save();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_el_perfil_muestra_el_rol(): void
    {
        $this->actingAs(User::factory()->create())->get(route('profile.edit'))
            ->assertSee('Rol en el sistema')->assertSee('Bodeguero');
    }
}
