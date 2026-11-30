<?php

namespace Tests\Feature;

use App\Models\Entrada;
use App\Models\Movimiento;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EntradasTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CatalogoInicialSeeder::class);
        $this->usuario = User::factory()->create(['rut' => '11.111.111-1', 'cargo' => 'Encargado de Bodega']);
        $this->actingAs($this->usuario);
    }

    private function datosEntrada(array $extra = []): array
    {
        $carta = Producto::where('codigo', 'PAP-CARTA')->first();
        $oficio = Producto::where('codigo', 'PAP-OFICIO')->first();

        return array_merge([
            'fecha' => now()->subHour()->format('Y-m-d\TH:i'),
            'proveedor_id' => Proveedor::firstOrCreate(['rut' => '76086428-5'], ['razon_social' => 'Librería Central SpA'])->id,
            'tipo_documento' => 'Factura',
            'numero_documento' => '4521',
            'entregado_por_nombre' => 'Pedro Soto',
            'entregado_por_rut' => '12.345.678-5',
            'entregado_por_cargo' => 'Repartidor',
            'observaciones' => 'Se recibe conforme.',
            'items' => [
                ['producto_id' => $carta->id, 'cantidad' => 50, 'precio_unitario' => 3500],
                ['producto_id' => $oficio->id, 'cantidad' => 30, 'precio_unitario' => ''],
            ],
        ], $extra);
    }

    public function test_registra_entrada_suma_stock_genera_folio_y_kardex(): void
    {
        $this->get(route('entradas.create'))->assertOk();

        $respuesta = $this->post(route('entradas.store'), $this->datosEntrada());

        $entrada = Entrada::first();
        $respuesta->assertRedirect(route('entradas.show', $entrada));

        $this->assertSame('AR-'.now()->year.'-0001', $entrada->folio);
        $this->assertSame('pendiente_firma', $entrada->estado);
        $this->assertSame($this->usuario->id, $entrada->user_id);
        $this->assertSame('12345678-5', $entrada->entregado_por_rut);
        $this->assertCount(2, $entrada->detalles);

        $this->assertSame(50, Producto::where('codigo', 'PAP-CARTA')->value('stock_actual'));
        $this->assertSame(30, Producto::where('codigo', 'PAP-OFICIO')->value('stock_actual'));

        $mov = Movimiento::where('producto_id', Producto::where('codigo', 'PAP-CARTA')->value('id'))->first();
        $this->assertSame('entrada', $mov->tipo);
        $this->assertSame(0, $mov->stock_anterior);
        $this->assertSame(50, $mov->stock_posterior);
        $this->assertTrue($mov->documento->is($entrada));

        // Segunda entrada: folio correlativo y saldo acumulado
        $this->post(route('entradas.store'), $this->datosEntrada([
            'proveedor_id' => null,
            'tipo_documento' => 'Inventario inicial',
            'items' => [['producto_id' => Producto::where('codigo', 'PAP-CARTA')->value('id'), 'cantidad' => 10]],
        ]));
        $this->assertSame('AR-'.now()->year.'-0002', Entrada::latest('id')->value('folio'));
        $this->assertSame(60, Producto::where('codigo', 'PAP-CARTA')->value('stock_actual'));
        $this->assertSame(50, Movimiento::latest('id')->value('stock_anterior'));
    }

    public function test_listado_detalle_y_acta_pdf(): void
    {
        $this->post(route('entradas.store'), $this->datosEntrada());
        $entrada = Entrada::first();

        $this->get(route('entradas.index'))->assertOk()->assertSee($entrada->folio);
        $this->get(route('entradas.show', $entrada))->assertOk()->assertSee('Pedro Soto')->assertSee('Librería Central SpA');

        $pdf = $this->get(route('entradas.acta', $entrada));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->get(route('entradas.acta', [$entrada, 'descargar' => 1]))
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=Acta-Recepcion-'.$entrada->folio.'.pdf');
    }

    public function test_validaciones(): void
    {
        $carta = Producto::where('codigo', 'PAP-CARTA')->value('id');

        $this->post(route('entradas.store'), $this->datosEntrada(['items' => []]))->assertSessionHasErrors('items');
        $this->post(route('entradas.store'), $this->datosEntrada(['items' => [
            ['producto_id' => $carta, 'cantidad' => 1], ['producto_id' => $carta, 'cantidad' => 2],
        ]]))->assertSessionHasErrors('items.1.producto_id');
        $this->post(route('entradas.store'), $this->datosEntrada(['items' => [['producto_id' => $carta, 'cantidad' => 0]]]))
            ->assertSessionHasErrors('items.0.cantidad');
        $this->post(route('entradas.store'), $this->datosEntrada(['entregado_por_rut' => '12.345.678-0']))
            ->assertSessionHasErrors('entregado_por_rut');

        $this->assertSame(0, Entrada::count());
        $this->assertSame(0, Producto::where('codigo', 'PAP-CARTA')->value('stock_actual'));
    }

    public function test_el_folio_reinicia_en_0001_al_cambiar_de_anio(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-31 17:00'));
        $this->post(route('entradas.store'), $this->datosEntrada());
        $this->post(route('entradas.store'), $this->datosEntrada());

        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-01-02 09:00'));
        $this->post(route('entradas.store'), $this->datosEntrada());
        $this->post(route('entradas.store'), $this->datosEntrada());

        $this->assertSame(['AR-2026-0001', 'AR-2026-0002', 'AR-2027-0001', 'AR-2027-0002'], Entrada::orderBy('id')->pluck('folio')->all());
        // El stock no se reinicia con el año: se acumula
        $this->assertSame(4 * 50, Producto::where('codigo', 'PAP-CARTA')->value('stock_actual'));
    }

    public function test_la_fecha_la_pone_el_sistema(): void
    {
        $this->travelTo(now()->setTime(15, 30, 0));
        // Aunque se envíe una fecha a mano (pasada o futura), se ignora y se usa la hora actual
        $this->post(route('entradas.store'), $this->datosEntrada(['fecha' => '2020-01-01T08:00']))->assertRedirect();
        $this->assertSame(now()->format('Y-m-d H:i'), Entrada::latest('id')->first()->fecha->format('Y-m-d H:i'));
        $this->assertSame(now()->format('Y-m-d H:i'), \App\Models\Movimiento::latest('id')->first()->fecha->format('Y-m-d H:i'));

        $this->get(route('entradas.create'))->assertSee('Se registra automáticamente al guardar')->assertDontSee('type="datetime-local"', false);
    }

    public function test_perfil_guarda_rut_y_cargo(): void
    {
        $this->patch(route('profile.update'), [
            'name' => 'Encargado', 'email' => $this->usuario->email, 'rut' => '12.345.678-5', 'cargo' => 'Soporte TI',
        ])->assertSessionHasNoErrors();

        $this->assertSame('12345678-5', $this->usuario->fresh()->rut);
        $this->assertSame('Soporte TI', $this->usuario->fresh()->cargo);
    }
}
