<?php

namespace Tests\Feature;

use App\Models\Departamento;
use App\Models\Producto;
use App\Models\Receptor;
use App\Models\Salida;
use App\Models\User;
use App\Services\InventarioService;
use App\Services\ReporteConsumo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Paso 8: reportes de consumo, proyección de stock y dashboard.
 */
class ReportesTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;
    private Producto $carta;   // precio 3.500, mínimo 20
    private Producto $oficio;  // sin precio, mínimo 20
    private Departamento $finanzas;
    private Departamento $rrhh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-20 12:00'));

        $this->seed(\Database\Seeders\CatalogoInicialSeeder::class);
        $this->usuario = User::factory()->admin()->create();
        $this->actingAs($this->usuario);

        $this->carta = Producto::where('codigo', 'PAP-CARTA')->first();
        $this->carta->update(['precio_referencia' => 3500]);
        $this->oficio = Producto::where('codigo', 'PAP-OFICIO')->first();
        $this->oficio->update(['precio_referencia' => null]);
        $this->finanzas = Departamento::where('nombre', 'Finanzas')->first();
        $this->rrhh = Departamento::where('nombre', 'Recursos Humanos')->first();

        $s = app(InventarioService::class);
        $s->registrarEntrada(['fecha' => Carbon::parse('2026-08-01'), 'tipo_documento' => 'Factura', 'entregado_por_nombre' => 'Pedro Soto'], [
            ['producto_id' => $this->carta->id, 'cantidad' => 200, 'precio_unitario' => 3500],
            ['producto_id' => $this->oficio->id, 'cantidad' => 100, 'precio_unitario' => null],
        ], $this->usuario);

        // Noviembre: Finanzas 30 carta + 80 oficio. Septiembre: RRHH 20 carta. Noviembre: Finanzas 5 carta (anulada)
        $this->entregar($this->finanzas, '2026-11-10', [[$this->carta, 30], [$this->oficio, 80]]);
        $this->entregar($this->rrhh, '2026-09-15', [[$this->carta, 20]]);
        $anulada = $this->entregar($this->finanzas, '2026-11-12', [[$this->carta, 5]]);
        $s->anularSalida($anulada, 'Entrega duplicada por error', $this->usuario);
        // Carta: 200 − 30 − 20 = 150. Oficio: 100 − 80 = 20.
    }

    private function entregar(Departamento $depto, string $fecha, array $items): Salida
    {
        $receptor = Receptor::firstOrCreate(['nombre' => "Receptor {$depto->nombre}"], ['departamento_id' => $depto->id]);

        return app(InventarioService::class)->registrarSalida([
            'fecha' => Carbon::parse($fecha.' 10:00'), 'departamento_id' => $depto->id, 'receptor_id' => $receptor->id,
            'recibido_por_nombre' => $receptor->nombre,
        ], collect($items)->map(fn ($i) => ['producto_id' => $i[0]->id, 'cantidad' => $i[1]])->all(), $this->usuario);
    }

    public function test_totales_descuentan_anulaciones_y_valoran_con_precio_congelado(): void
    {
        $t = app(ReporteConsumo::class)->totales(['desde' => '2025-12-01', 'hasta' => '2026-11-20']);

        $this->assertSame(130, $t->unidades);          // 30 + 80 + 20 (la anulada se compensa)
        $this->assertEqualsWithDelta(175000, $t->valor, 0.01); // (30 + 20) × 3.500; oficio sin precio
        $this->assertSame(2, $t->actas);               // la anulada no cuenta
        $this->assertSame(2, $t->departamentos);
        $this->assertSame(80, $t->unidades_sin_precio);
    }

    public function test_reporte_de_consumo_ranking_meses_y_productos(): void
    {
        $r = $this->get(route('reportes.consumo'))->assertOk();

        $deptos = $r->viewData('departamentos');
        $this->assertSame(['Finanzas', 'Recursos Humanos'], $deptos->pluck('nombre')->all());
        $this->assertSame([110, 20], $deptos->pluck('unidades')->all());

        $meses = $r->viewData('meses');
        $this->assertCount(12, $meses); // dic-2025 a nov-2026, incluidos los meses en 0
        $this->assertSame(20, $meses->firstWhere('mes', '2026-09')->unidades);
        $this->assertSame(110, $meses->firstWhere('mes', '2026-11')->unidades);
        $this->assertSame(0, $meses->firstWhere('mes', '2026-10')->unidades);

        $this->assertSame([$this->oficio->id, $this->carta->id], $r->viewData('productos')->pluck('id')->all());

        $r->assertSee('Consumo por centro de costo')->assertSee('data-grafico', false);
    }

    public function test_metrica_en_pesos_reordena_el_ranking(): void
    {
        $r = $this->get(route('reportes.consumo', ['metrica' => 'valor']))->assertOk();

        // En pesos Finanzas = 30 × 3.500 = 105.000 y RRHH = 70.000; oficio (sin precio) queda al final en productos
        $this->assertEqualsWithDelta(105000, $r->viewData('departamentos')->first()->valor, 0.01);
        $this->assertSame($this->carta->id, $r->viewData('productos')->first()->id);
        $r->assertSee('80 unid. sin precio de referencia');
    }

    public function test_filtros_de_periodo_y_departamento(): void
    {
        $r = $this->get(route('reportes.consumo', ['periodo' => 'mes_actual']))->assertOk();
        $this->assertSame(110, $r->viewData('totales')->unidades);
        $this->assertCount(1, $r->viewData('meses'));

        $r = $this->get(route('reportes.consumo', ['periodo' => 'personalizado', 'desde' => '2026-09-01', 'hasta' => '2026-09-30']))->assertOk();
        $this->assertSame(20, $r->viewData('totales')->unidades);

        $r = $this->get(route('reportes.consumo', ['departamento_id' => $this->finanzas->id, 'producto_id' => $this->carta->id]))->assertOk();
        $this->assertSame(30, $r->viewData('totales')->unidades);

        $this->get(route('reportes.consumo', ['periodo' => 'personalizado']))->assertSessionHasErrors('desde');

        $r = $this->get(route('reportes.consumo', ['periodo' => 'anio_anterior']))->assertOk();
        $this->assertSame(0, $r->viewData('totales')->unidades);
        $r->assertSee('No hay entregas en el período');
    }

    public function test_proyeccion_de_stock(): void
    {
        $r = $this->get(route('reportes.proyeccion'))->assertOk();
        $filas = $r->viewData('filas')->keyBy(fn ($f) => $f->producto->codigo);

        // Oficio: 80 en 90 días → 0,89/día; stock 20 → 22 días → crítico, ya en el mínimo
        $this->assertSame('critico', $filas['PAP-OFICIO']->estado);
        $this->assertSame(22, $filas['PAP-OFICIO']->dias_cobertura);
        $this->assertSame(0, $filas['PAP-OFICIO']->dias_al_minimo);
        $this->assertSame('2026-12-12', $filas['PAP-OFICIO']->fecha_agotamiento->toDateString());

        // Carta: 50 en 90 días → 0,56/día; stock 150 → 270 días
        $this->assertSame('ok', $filas['PAP-CARTA']->estado);
        $this->assertSame(270, $filas['PAP-CARTA']->dias_cobertura);

        $this->assertSame('agotado', $filas['PAP-OPALINA']->estado);

        // Orden: agotados, críticos, ..., sin consumo al final
        $this->assertSame('agotado', $r->viewData('filas')->first()->estado);
        $r->assertSee('Menos de 30 días')->assertSee('Ya está en el mínimo');
    }

    public function test_dashboard_con_indicadores_y_graficos(): void
    {
        $r = $this->get(route('dashboard'))->assertOk();

        $this->assertSame(110, $r->viewData('mes')->unidades);
        $this->assertSame(1, $r->viewData('mes')->actas);
        $this->assertSame(0, $r->viewData('mesAnterior')->unidades);
        $this->assertCount(6, $r->viewData('meses'));
        $this->assertSame('Finanzas', $r->viewData('topDepartamentos')->first()->nombre);

        $r->assertSee('Unidades entregadas por mes')
            ->assertSee('Centros de costo con más consumo')
            ->assertSee('Alertas de stock mínimo')
            ->assertSee(route('reportes.consumo'));
    }
}
