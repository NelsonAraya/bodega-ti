<?php

namespace Tests\Feature;

use App\Models\Departamento;
use App\Models\Producto;
use App\Models\Receptor;
use App\Models\User;
use App\Services\InventarioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Paso 7: alertas de stock mínimo (solo en pantalla).
 */
class AlertasStockTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;
    private Producto $carta;    // mínimo 20
    private Producto $oficio;   // mínimo 20
    private Producto $opalina;  // mínimo 5
    private Departamento $depto;
    private Receptor $receptor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CatalogoInicialSeeder::class);
        $this->usuario = User::factory()->admin()->create();
        $this->actingAs($this->usuario);

        $this->carta = Producto::where('codigo', 'PAP-CARTA')->first();
        $this->oficio = Producto::where('codigo', 'PAP-OFICIO')->first();
        $this->opalina = Producto::where('codigo', 'PAP-OPALINA')->first();

        // Deja solo los tres productos de papel con mínimo, para controlar el escenario
        Producto::whereNotIn('id', [$this->carta->id, $this->oficio->id, $this->opalina->id])->update(['stock_minimo' => 0]);

        // Carta 100 (sobre el mínimo), oficio 20 (en el mínimo), opalina 0 (agotado)
        app(InventarioService::class)->registrarEntrada([
            'fecha' => now()->subDays(2), 'tipo_documento' => 'Factura', 'entregado_por_nombre' => 'Pedro Soto',
        ], [
            ['producto_id' => $this->carta->id, 'cantidad' => 100, 'precio_unitario' => null],
            ['producto_id' => $this->oficio->id, 'cantidad' => 20, 'precio_unitario' => null],
        ], $this->usuario);

        $this->depto = Departamento::where('nombre', 'Finanzas')->first();
        $this->receptor = Receptor::create(['nombre' => 'María González', 'departamento_id' => $this->depto->id]);
    }

    public function test_scope_en_alerta(): void
    {
        $ids = Producto::enAlerta()->pluck('id')->sort()->values()->all();
        $this->assertSame(collect([$this->oficio->id, $this->opalina->id])->sort()->values()->all(), $ids);

        // Mínimo 0 no genera alerta aunque esté en 0
        $this->opalina->update(['stock_minimo' => 0]);
        $this->assertFalse($this->opalina->fresh()->bajo_stock);
        $this->assertSame([$this->oficio->id], Producto::enAlerta()->pluck('id')->all());

        // Inactivo no genera alerta
        $this->oficio->update(['activo' => false]);
        $this->assertSame(0, Producto::enAlerta()->count());
    }

    public function test_contador_en_menu_y_panel_en_inicio(): void
    {
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('alertas.stock'))
            ->assertSee('2 productos requieren reposición')
            ->assertSee('1 agotado')
            ->assertSee('Agotado')
            ->assertSee('En el mínimo')
            ->assertSee('Opalina carta 180 g')
            ->assertDontSee('Resma papel carta 75 g (500 hojas)');

        // Contador rojo junto a "Alertas" en el menú, visible en cualquier pantalla
        $html = $this->get(route('productos.index'))->getContent();
        $this->assertMatchesRegularExpression('/Alertas\s*<span[^>]*bg-red-600[^>]*>2<\/span>/', $html);

        Producto::query()->update(['stock_minimo' => 0]);
        $html = $this->get(route('productos.index'))->getContent();
        $this->assertDoesNotMatchRegularExpression('/Alertas\s*<span/', $html);
    }

    public function test_listado_de_reposicion(): void
    {
        // Consumo reciente de oficio: entrega 5 → queda 15, faltan 5
        $this->entregar($this->oficio, 5);

        $r = $this->get(route('alertas.stock'))->assertOk();
        $productos = $r->viewData('productos');

        $this->assertSame([$this->opalina->id, $this->oficio->id], $productos->pluck('id')->all()); // agotado primero
        $this->assertSame(5, $productos->firstWhere('id', $this->oficio->id)->faltante);
        $this->assertSame(5, $productos->firstWhere('id', $this->opalina->id)->faltante);
        $this->assertEquals(5, $r->viewData('consumo')[$this->oficio->id]);
        $r->assertSee('Bajo mínimo')->assertSee('Nunca'); // opalina nunca ha ingresado

        $soloAgotados = $this->get(route('alertas.stock', ['agotados' => 1]))->viewData('productos');
        $this->assertSame([$this->opalina->id], $soloAgotados->pluck('id')->all());
    }

    public function test_sin_alertas_muestra_mensaje(): void
    {
        Producto::query()->update(['stock_minimo' => 0]);

        $this->get(route('alertas.stock'))->assertOk()->assertSee('Todo el stock está sobre el mínimo');
        $this->get(route('dashboard'))->assertOk()->assertSee('Todo el stock está sobre el mínimo');
    }

    public function test_salida_que_deja_bajo_el_minimo_muestra_aviso(): void
    {
        // Carta 100 → entrega 85 → queda 15 (mínimo 20)
        $this->post(route('salidas.store'), $this->datosSalida($this->carta, 85))
            ->assertRedirect()
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'Resma papel carta 75 g (500 hojas) quedó con 15 (mínimo 20)'));
    }

    public function test_salida_sobre_el_minimo_no_muestra_aviso(): void
    {
        $this->post(route('salidas.store'), $this->datosSalida($this->carta, 10))
            ->assertRedirect()
            ->assertSessionHas('success')
            ->assertSessionMissing('warning');
    }

    private function datosSalida(Producto $producto, int $cantidad): array
    {
        return [
            'fecha' => now()->subHour()->format('Y-m-d\TH:i'),
            'departamento_id' => $this->depto->id,
            'receptor_id' => $this->receptor->id,
            'items' => [['producto_id' => $producto->id, 'cantidad' => $cantidad]],
        ];
    }

    private function entregar(Producto $producto, int $cantidad): void
    {
        app(InventarioService::class)->registrarSalida([
            'fecha' => now()->subHour(), 'departamento_id' => $this->depto->id,
            'receptor_id' => $this->receptor->id, 'recibido_por_nombre' => $this->receptor->nombre,
        ], [['producto_id' => $producto->id, 'cantidad' => $cantidad]], $this->usuario);
    }
}
