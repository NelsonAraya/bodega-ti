<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Departamento;
use App\Models\Producto;
use App\Models\Receptor;
use App\Models\User;
use App\Support\Rut;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MantenedoresTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CatalogoInicialSeeder::class);
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_todas_las_pantallas_cargan(): void
    {
        foreach (['dashboard', 'productos.index', 'productos.create', 'categorias.index', 'categorias.create', 'tipos-categoria.index', 'tipos-categoria.create',
            'departamentos.index', 'departamentos.create', 'receptores.index', 'receptores.create',
            'proveedores.index', 'proveedores.create'] as $ruta) {
            $this->get(route($ruta))->assertOk();
        }

        $this->get(route('productos.edit', Producto::first()))->assertOk()->assertSee('Editar producto');
        $this->get(route('productos.index', ['q' => 'carta', 'bajo_stock' => 1]))->assertOk()->assertSee('PAP-CARTA');
    }

    public function test_crear_producto_genera_codigo_y_no_permite_modificar_stock(): void
    {
        $this->post(route('productos.store'), [
            'nombre' => 'Tinta Epson T544 Negro',
            'categoria_id' => Categoria::where('nombre', 'Tinta')->value('id'),
            'unidad_medida' => 'Botella',
            'stock_minimo' => 4,
            'stock_actual' => 999,
            'activo' => 1,
        ])->assertRedirect(route('productos.index'));

        $producto = Producto::where('nombre', 'Tinta Epson T544 Negro')->first();
        $this->assertMatchesRegularExpression('/^PROD-\d{4}$/', $producto->codigo);
        $this->assertSame(0, $producto->stock_actual);
    }

    public function test_receptor_valida_y_normaliza_rut(): void
    {
        $depto = Departamento::first();

        $this->post(route('receptores.store'), ['nombre' => 'X', 'rut' => '12.345.678-0', 'departamento_id' => $depto->id])
            ->assertSessionHasErrors('rut');

        $this->post(route('receptores.store'), ['nombre' => 'Juan Pérez', 'rut' => '12.345.678-5', 'departamento_id' => $depto->id, 'activo' => 1])
            ->assertRedirect(route('receptores.index'));

        $receptor = Receptor::first();
        $this->assertSame('12345678-5', $receptor->rut);
        $this->assertSame('12.345.678-5', $receptor->rut_formateado);
        $this->get(route('receptores.index'))->assertSee('12.345.678-5');
    }

    public function test_receptor_guarda_nombre_con_mayuscula_inicial(): void
    {
        $depto = Departamento::first();

        $this->post(route('receptores.store'), ['nombre' => '  maría JOSÉ   de la fuente ', 'departamento_id' => $depto->id, 'activo' => 1])
            ->assertRedirect(route('receptores.index'));
        $receptor = Receptor::first();
        $this->assertSame('María José de la Fuente', $receptor->nombre);

        $this->put(route('receptores.update', $receptor), ['nombre' => 'PEDRO SOTO', 'departamento_id' => $depto->id, 'activo' => 1]);
        $this->assertSame('Pedro Soto', $receptor->fresh()->nombre);

        // Igual cuando se crea desde una salida ("persona nueva"), que usa el mismo modelo
        $this->assertSame("Ana O'Higgins", Receptor::create(['nombre' => "ana o'higgins", 'departamento_id' => $depto->id])->nombre);
    }

    public function test_no_elimina_departamento_con_receptores_y_si_permite_desactivar(): void
    {
        $depto = Departamento::first();
        Receptor::create(['nombre' => 'Ana', 'departamento_id' => $depto->id]);

        $this->delete(route('departamentos.destroy', $depto))->assertSessionHas('error');
        $this->assertModelExists($depto);

        $this->put(route('departamentos.update', $depto), ['nombre' => $depto->nombre])->assertRedirect();
        $this->assertFalse($depto->fresh()->activo);
    }

    public function test_mantenedor_de_areas_y_departamento_solo_elige_de_la_lista(): void
    {
        // Crear un área desde su mantenedor
        $this->post(route('areas.store'), ['nombre' => '  Atención   Primaria ', 'activo' => '1'])->assertRedirect(route('areas.index'));
        $area = \App\Models\Area::where('nombre', 'Atención Primaria')->firstOrFail();
        $this->post(route('areas.store'), ['nombre' => 'Atención Primaria', 'activo' => '1'])->assertSessionHasErrors('nombre');
        $this->get(route('areas.index'))->assertOk()->assertSee('Atención Primaria')->assertSee('Administración Central');

        // El departamento la elige de la lista
        $this->get(route('departamentos.create'))->assertSee('<option value="'.$area->id.'"', false);
        $this->post(route('departamentos.store'), ['nombre' => 'CESFAM Sur', 'area_id' => $area->id, 'activo' => '1'])->assertRedirect(route('departamentos.index'));
        $cesfam = Departamento::where('nombre', 'CESFAM Sur')->first();
        $this->assertSame('Atención Primaria', $cesfam->area->nombre);
        $this->get(route('departamentos.index', ['area_id' => $area->id]))->assertSee('CESFAM Sur')->assertDontSee('Finanzas');

        // No se puede escribir un área a mano ni usar una que no existe
        $this->post(route('departamentos.store'), ['nombre' => 'Otro depto', 'area_id' => 'cualquier cosa'])->assertSessionHasErrors('area_id');
        $this->post(route('departamentos.store'), ['nombre' => 'Otro depto', 'area_id' => 9999])->assertSessionHasErrors('area_id');

        // Un área desactivada ya no se ofrece a departamentos nuevos, pero el que la tenía la conserva
        $area->update(['activo' => false]);
        $this->post(route('departamentos.store'), ['nombre' => 'Otro depto', 'area_id' => $area->id])->assertSessionHasErrors('area_id');
        $this->put(route('departamentos.update', $cesfam), ['nombre' => 'CESFAM Sur', 'area_id' => $area->id, 'activo' => '1'])->assertSessionHasNoErrors();

        // Un área con departamentos no se elimina
        $this->delete(route('areas.destroy', $area))->assertSessionHas('error');
        $this->assertModelExists($area);
    }

    public function test_departamento_guarda_nombre_con_mayuscula_inicial_y_sigla_en_mayusculas(): void
    {
        $casos = [
            // [escrito, sigla escrita, nombre guardado, sigla guardada]
            ['  gestión   de personas ', 'gdp', 'Gestión de Personas', 'GDP'],
            ['área de educación municipal', ' daem ', 'Área de Educación Municipal', 'DAEM'],
            ['CESFAM norte', 'cesfam-n', 'CESFAM Norte', 'CESFAM-N'],
            ['OFICINA DE PARTES', '', 'Oficina de Partes', null],
            ['liceo a-1 del norte', 'a1', 'Liceo A-1 del Norte', 'A1'],
        ];
        foreach ($casos as [$nombre, $sigla, $nombreEsperado, $siglaEsperada]) {
            $this->post(route('departamentos.store'), ['nombre' => $nombre, 'sigla' => $sigla, 'activo' => '1'])->assertSessionHasNoErrors();
            $d = Departamento::where('nombre', $nombreEsperado)->first();
            $this->assertNotNull($d, "No se guardó como «{$nombreEsperado}»");
            $this->assertSame($siglaEsperada, $d->sigla);
        }

        // Escrito con otras mayúsculas, cuenta como el mismo departamento
        $this->post(route('departamentos.store'), ['nombre' => 'gestión DE personas'])->assertSessionHasErrors('nombre');

        // También al editar
        $d = Departamento::where('nombre', 'Gestión de Personas')->first();
        $this->put(route('departamentos.update', $d), ['nombre' => 'personas y gestión', 'sigla' => 'pyg', 'activo' => '1']);
        $this->assertSame(['Personas y Gestión', 'PYG'], [$d->fresh()->nombre, $d->fresh()->sigla]);
    }

    public function test_rol_consulta_no_entra_a_areas(): void
    {
        $this->actingAs(User::factory()->consulta()->create());
        $this->get(route('areas.index'))->assertForbidden();
        $this->get(route('areas.create'))->assertForbidden();
        $this->post(route('areas.store'), ['nombre' => 'Intrusa'])->assertForbidden();
    }

    public function test_rut_digito_verificador(): void
    {
        $this->assertTrue(Rut::esValido('11.111.111-1'));
        $this->assertTrue(Rut::esValido('76.086.428-5'));
        $this->assertFalse(Rut::esValido('11.111.111-2'));
    }
}
