<?php

namespace Tests\Feature;

use App\Models\Departamento;
use App\Models\Producto;
use App\Models\Receptor;
use App\Models\Salida;
use App\Models\User;
use App\Services\InventarioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Paso 6: kardex por producto y por departamento.
 */
class KardexTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;
    private Producto $carta;
    private Producto $oficio;
    private Departamento $finanzas;
    private Departamento $rrhh;
    private Salida $salidaAnulada;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CatalogoInicialSeeder::class);
        $this->usuario = User::factory()->admin()->create(['name' => 'Juan Bodega']);
        $this->actingAs($this->usuario);

        $this->carta = Producto::where('codigo', 'PAP-CARTA')->first();
        $this->oficio = Producto::where('codigo', 'PAP-OFICIO')->first();
        $this->finanzas = Departamento::where('nombre', 'Finanzas')->first();
        $this->rrhh = Departamento::where('nombre', 'Recursos Humanos')->first();

        $s = app(InventarioService::class);

        // Carta: +100 (AR-0001) → −30 Finanzas (AE-0001) → −20 RRHH (AE-0002) → −5 Finanzas (AE-0003, anulada → +5)
        $s->registrarEntrada(['fecha' => now()->subDays(10), 'tipo_documento' => 'Factura', 'entregado_por_nombre' => 'Pedro Soto'],
            [['producto_id' => $this->carta->id, 'cantidad' => 100, 'precio_unitario' => null],
             ['producto_id' => $this->oficio->id, 'cantidad' => 40, 'precio_unitario' => null]], $this->usuario);

        $this->entregar($this->finanzas, now()->subDays(5), [[$this->carta, 30], [$this->oficio, 8]]);
        $this->entregar($this->rrhh, now()->subDays(3), [[$this->carta, 20]]);
        $this->salidaAnulada = $this->entregar($this->finanzas, now()->subDays(1), [[$this->carta, 5]]);
        $s->anularSalida($this->salidaAnulada, 'Entrega duplicada por error', $this->usuario);
    }

    private function entregar(Departamento $depto, $fecha, array $items): Salida
    {
        $receptor = Receptor::firstOrCreate(['nombre' => "Receptor {$depto->nombre}"], ['departamento_id' => $depto->id]);

        return app(InventarioService::class)->registrarSalida([
            'fecha' => $fecha, 'departamento_id' => $depto->id, 'receptor_id' => $receptor->id,
            'recibido_por_nombre' => $receptor->nombre,
        ], collect($items)->map(fn ($i) => ['producto_id' => $i[0]->id, 'cantidad' => $i[1]])->all(), $this->usuario);
    }

    public function test_menu_y_listado_de_productos(): void
    {
        $this->get(route('dashboard'))->assertSee(route('kardex.productos'));
        $this->get(route('kardex'))->assertRedirect(route('kardex.productos'));

        $this->get(route('kardex.productos'))
            ->assertOk()
            ->assertSee('Resma papel carta 75 g (500 hojas)')
            ->assertSee('Ver kardex');

        $listado = $this->get(route('kardex.productos', ['q' => 'oficio']))->assertOk()->viewData('productos');
        $this->assertSame(['PAP-OFICIO'], $listado->pluck('codigo')->all());
        $this->assertSame(2, $listado->first()->movimientos_count);
    }

    /** Caso planteado por el usuario: ingresan 700, salen 50 y se anula esa salida → ingresos 700, no 750. */
    public function test_anulaciones_no_inflan_ingresos_ni_egresos(): void
    {
        $s = app(InventarioService::class);
        $toner = Producto::where('codigo', 'PAP-OPALINA')->first();

        $s->registrarEntrada(['fecha' => now()->subDays(2), 'tipo_documento' => 'Factura', 'entregado_por_nombre' => 'Proveedor'],
            [['producto_id' => $toner->id, 'cantidad' => 700, 'precio_unitario' => null]], $this->usuario);
        $salida = $this->entregar($this->finanzas, now()->subDay(), [[$toner, 50]]);
        $s->anularSalida($salida, 'Se devolvió completa', $this->usuario);

        $r = $this->get(route('kardex.productos', ['producto_id' => $toner->id]))->assertOk();
        $t = $r->viewData('totales');
        $this->assertEquals([700, 0, 700], [$t->ingresos, $t->egresos, $r->viewData('saldoFinal')]);
        $r->assertSee('se descontaron 50 devueltas por anulación');

        // Y si se anula un ingreso, descuenta de ingresos (no aparece como egreso)
        $otraEntrada = $s->registrarEntrada(['fecha' => now(), 'tipo_documento' => 'Factura', 'entregado_por_nombre' => 'Proveedor'],
            [['producto_id' => $toner->id, 'cantidad' => 100, 'precio_unitario' => null]], $this->usuario);
        $s->anularEntrada($otraEntrada, 'Factura duplicada', $this->usuario);

        $t = $this->get(route('kardex.productos', ['producto_id' => $toner->id]))->viewData('totales');
        $this->assertEquals([700, 0, 100], [$t->ingresos, $t->egresos, $t->ingresos_anulados]);
        $this->assertSame(700, $toner->fresh()->stock_actual);
    }

    public function test_kardex_de_producto_muestra_movimientos_saldos_y_totales(): void
    {
        $respuesta = $this->get(route('kardex.productos', ['producto_id' => $this->carta->id]))->assertOk();

        $movimientos = $respuesta->viewData('movimientos');
        $this->assertSame(['entrada', 'salida', 'salida', 'salida', 'anulacion'], $movimientos->pluck('tipo')->all());
        $this->assertSame([100, 70, 50, 45, 50], $movimientos->pluck('stock_posterior')->all());

        $totales = $respuesta->viewData('totales');
        // La anulación no suma a ingresos: descuenta de egresos (la salida anulada)
        $this->assertEquals(100, $totales->ingresos);
        $this->assertEquals(50, $totales->egresos);  // 30 + 20 + 5 − 5 anulada
        $this->assertEquals(5, $totales->egresos_anulados);
        $this->assertEquals(0, $totales->ingresos_anulados);
        $this->assertSame([[100, null], [null, 30], [null, 20], [null, 5], [null, -5]],
            $movimientos->getCollection()->map->columnasKardex()->all());
        $this->assertSame(0, $respuesta->viewData('saldoInicial'));
        $this->assertSame(50, $respuesta->viewData('saldoFinal'));

        $respuesta->assertSee('AR-'.now()->year.'-0001')
            ->assertSee('AE-'.now()->year.'-0003')
            ->assertSee('Anulación')
            ->assertSee(route('salidas.show', $this->salidaAnulada));
    }

    public function test_kardex_de_producto_filtra_por_fecha_y_tipo(): void
    {
        $r = $this->get(route('kardex.productos', [
            'producto_id' => $this->carta->id,
            'desde' => now()->subDays(6)->toDateString(),
            'hasta' => now()->subDays(2)->toDateString(),
        ]))->assertOk();

        $this->assertSame([70, 50], $r->viewData('movimientos')->pluck('stock_posterior')->all());
        $this->assertSame(100, $r->viewData('saldoInicial'));
        $this->assertSame(50, $r->viewData('saldoFinal'));

        $r = $this->get(route('kardex.productos', ['producto_id' => $this->carta->id, 'tipo' => 'anulacion']))->assertOk();
        $this->assertCount(1, $r->viewData('movimientos'));

        // Rango de fechas inválido
        $this->from(route('kardex.productos'))
            ->get(route('kardex.productos', ['desde' => '2026-05-10', 'hasta' => '2026-05-01']))
            ->assertSessionHasErrors('hasta');
    }

    public function test_resumen_por_departamento_ordenado_por_consumo_neto(): void
    {
        $r = $this->get(route('kardex.departamentos'))->assertOk();
        $filas = $r->viewData('filas');

        // Finanzas: 30 + 8 + 5 entregadas, −5 anuladas = 38 neto; RRHH: 20
        $this->assertSame('Finanzas', $filas[0]->departamento->nombre);
        $this->assertSame(43, $filas[0]->entregado);
        $this->assertSame(5, $filas[0]->anulado);
        $this->assertSame(38, $filas[0]->neto);
        $this->assertSame(1, $filas[0]->actas); // la anulada no cuenta
        $this->assertSame('Recursos Humanos', $filas[1]->departamento->nombre);
        $this->assertSame(20, $filas[1]->neto);

        // Filtro por producto
        $filas = $this->get(route('kardex.departamentos', ['producto_id' => $this->oficio->id]))->viewData('filas');
        $this->assertSame(8, $filas->firstWhere('departamento.id', $this->finanzas->id)->neto);
        $this->assertSame(0, $filas->firstWhere('departamento.id', $this->rrhh->id)->neto);
    }

    public function test_kardex_de_departamento_totales_por_producto_y_detalle(): void
    {
        $r = $this->get(route('kardex.departamentos', ['departamento_id' => $this->finanzas->id]))->assertOk();

        $porProducto = $r->viewData('porProducto')->keyBy('producto_id');
        $this->assertEquals(35, $porProducto[$this->carta->id]->entregado);
        $this->assertEquals(5, $porProducto[$this->carta->id]->anulado);
        $this->assertEquals(30, $porProducto[$this->carta->id]->neto);
        $this->assertEquals(8, $porProducto[$this->oficio->id]->neto);

        $this->assertCount(4, $r->viewData('movimientos')); // 3 salidas + 1 anulación
        $r->assertSee('Receptor Finanzas')->assertDontSee('Receptor Recursos Humanos');
    }

    public function test_enlaces_desde_mantenedores(): void
    {
        $this->get(route('productos.index'))->assertSee(route('kardex.productos', ['producto_id' => $this->carta->id]), false);
        $this->get(route('departamentos.index'))->assertSee(route('kardex.departamentos', ['departamento_id' => $this->finanzas->id]), false);
    }
}
