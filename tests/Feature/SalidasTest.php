<?php

namespace Tests\Feature;

use App\Models\Departamento;
use App\Models\Movimiento;
use App\Models\Producto;
use App\Models\Receptor;
use App\Models\Salida;
use App\Models\User;
use App\Services\InventarioService;
use App\Services\StockInsuficienteException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalidasTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;
    private Producto $carta;
    private Producto $oficio;
    private Departamento $depto;
    private Receptor $receptor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CatalogoInicialSeeder::class);
        $this->usuario = User::factory()->create(['rut' => '11.111.111-1', 'cargo' => 'Encargado de Bodega']);
        $this->actingAs($this->usuario);

        $this->carta = Producto::where('codigo', 'PAP-CARTA')->first();
        $this->carta->update(['precio_referencia' => 3500]);
        $this->oficio = Producto::where('codigo', 'PAP-OFICIO')->first();

        // Stock inicial: 50 carta, 20 oficio
        app(InventarioService::class)->registrarEntrada([
            'fecha' => now()->subDay(), 'tipo_documento' => 'Inventario inicial', 'entregado_por_nombre' => 'Inventario',
        ], [
            ['producto_id' => $this->carta->id, 'cantidad' => 50, 'precio_unitario' => null],
            ['producto_id' => $this->oficio->id, 'cantidad' => 20, 'precio_unitario' => null],
        ], $this->usuario);

        $this->depto = Departamento::where('nombre', 'Finanzas')->first();
        $this->receptor = Receptor::create(['nombre' => 'María González', 'rut' => '12.345.678-5', 'cargo' => 'Secretaria', 'departamento_id' => $this->depto->id]);
    }

    private function datos(array $extra = []): array
    {
        return array_merge([
            'fecha' => now()->subHour()->format('Y-m-d\TH:i'),
            'departamento_id' => $this->depto->id,
            'receptor_id' => $this->receptor->id,
            'numero_solicitud' => 'MEMO-15',
            'motivo' => 'Reposición mensual',
            'items' => [
                ['producto_id' => $this->carta->id, 'cantidad' => 10],
                ['producto_id' => $this->oficio->id, 'cantidad' => 5],
            ],
        ], $extra);
    }

    public function test_registra_salida_descuenta_stock_y_genera_acta(): void
    {
        $this->get(route('salidas.create'))->assertOk()->assertSee('María González');

        $this->post(route('salidas.store'), $this->datos())->assertRedirect();

        $salida = Salida::first();
        $this->assertSame('AE-'.now()->year.'-0001', $salida->folio);
        $this->assertSame('María González', $salida->recibido_por_nombre);
        $this->assertSame('12345678-5', $salida->recibido_por_rut);
        $this->assertSame($this->usuario->id, $salida->user_id);

        $this->assertSame(40, $this->carta->fresh()->stock_actual);
        $this->assertSame(15, $this->oficio->fresh()->stock_actual);

        // Precio de referencia congelado en el detalle (para costo por departamento)
        $this->assertEquals(3500, $salida->detalles->firstWhere('producto_id', $this->carta->id)->precio_unitario);

        $mov = Movimiento::where('documento_type', 'salida')->where('producto_id', $this->carta->id)->first();
        $this->assertSame(-10, $mov->cantidad);
        $this->assertSame(50, $mov->stock_anterior);
        $this->assertSame(40, $mov->stock_posterior);
        $this->assertSame($this->depto->id, $mov->departamento_id);

        // El acta conserva los datos aunque luego se edite el receptor
        $this->receptor->update(['nombre' => 'Otro Nombre']);
        $this->get(route('salidas.show', $salida))->assertOk()->assertSee('María González');

        $pdf = $this->get(route('salidas.acta', $salida));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->get(route('salidas.index'))->assertOk()->assertSee($salida->folio);
    }

    public function test_no_permite_salida_sin_stock_suficiente(): void
    {
        $this->post(route('salidas.store'), $this->datos(['items' => [
            ['producto_id' => $this->carta->id, 'cantidad' => 51],
        ]]))->assertSessionHasErrors('items.0.cantidad');

        $this->assertSame(0, Salida::count());
        $this->assertSame(50, $this->carta->fresh()->stock_actual);
    }

    public function test_servicio_revierte_todo_si_un_producto_no_alcanza(): void
    {
        try {
            app(InventarioService::class)->registrarSalida([
                'fecha' => now(), 'departamento_id' => $this->depto->id, 'receptor_id' => $this->receptor->id,
                'recibido_por_nombre' => 'X',
            ], [
                ['producto_id' => $this->carta->id, 'cantidad' => 5],
                ['producto_id' => $this->oficio->id, 'cantidad' => 999],
            ], $this->usuario);
            $this->fail('Debió lanzar excepción');
        } catch (StockInsuficienteException) {
        }

        $this->assertSame(0, Salida::count());
        $this->assertSame(50, $this->carta->fresh()->stock_actual);
        $this->assertSame(0, Movimiento::where('tipo', 'salida')->count());
    }

    public function test_una_persona_puede_recibir_para_otro_centro_de_costo(): void
    {
        $otroDepto = Departamento::where('nombre', 'Informática')->first();

        $this->get(route('salidas.create'))->assertOk()->assertSee($this->receptor->nombre);
        $this->post(route('salidas.store'), $this->datos(['departamento_id' => $otroDepto->id]))->assertSessionHasNoErrors();

        $salida = Salida::first();
        $this->assertSame($otroDepto->id, $salida->departamento_id);
        $this->assertSame($this->receptor->id, $salida->receptor_id);
        $this->assertSame($this->depto->id, $this->receptor->fresh()->departamento_id); // su ficha no cambia
    }

    public function test_receptor_desactivado_no_se_puede_elegir(): void
    {
        $this->receptor->update(['activo' => false]);

        $this->post(route('salidas.store'), $this->datos())->assertSessionHasErrors('receptor_id');
        $this->assertSame(0, Salida::count());
    }

    public function test_persona_nueva_con_rut_ya_registrado_indica_quien_es(): void
    {
        $this->receptor->update(['rut' => '76.086.428-5']);
        $datos = $this->datos(['nuevo_receptor' => 1, 'nuevo_nombre' => 'Otro Nombre', 'nuevo_rut' => '76.086.428-5']);
        unset($datos['receptor_id']);

        $this->post(route('salidas.store'), $datos)->assertSessionHasErrors(['nuevo_rut' => "Este RUT ya está registrado: {$this->receptor->nombre} ({$this->depto->nombre}). Desmarque «persona nueva» y búsquela en la lista (puede recibir para cualquier centro de costo)."]);
        $this->assertSame(0, Salida::count());
    }

    public function test_salida_con_receptor_nuevo_lo_registra(): void
    {
        $datos = $this->datos(['nuevo_receptor' => 1, 'nuevo_nombre' => 'Juan Pérez', 'nuevo_rut' => '76.086.428-5', 'nuevo_cargo' => 'Analista']);
        unset($datos['receptor_id']);

        $this->post(route('salidas.store'), $datos)->assertRedirect();

        $nuevo = Receptor::where('nombre', 'Juan Pérez')->first();
        $this->assertNotNull($nuevo);
        $this->assertSame($this->depto->id, $nuevo->departamento_id);
        $this->assertSame($nuevo->id, Salida::first()->receptor_id);
        $this->assertSame('Analista', Salida::first()->recibido_por_cargo);
    }
}
