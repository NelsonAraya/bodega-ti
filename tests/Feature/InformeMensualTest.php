<?php

namespace Tests\Feature;

use App\Models\Departamento;
use App\Models\Producto;
use App\Models\Receptor;
use App\Models\Salida;
use App\Models\User;
use App\Services\InformeMensual;
use App\Services\InventarioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Informe mensual de consumo para jefatura: qué se entregó a cada departamento en el mes.
 */
class InformeMensualTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;
    private Producto $carta;   // precio 3.500
    private Producto $oficio;  // sin precio
    private Departamento $finanzas;
    private Departamento $rrhh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-20 12:00'));
        $this->seed(\Database\Seeders\CatalogoInicialSeeder::class);
        $this->usuario = User::factory()->admin()->create(['name' => 'Juan Bodega', 'rut' => '11.111.111-1', 'cargo' => 'Encargado de Bodega']);
        $this->actingAs($this->usuario);

        $this->carta = Producto::where('codigo', 'PAP-CARTA')->first();
        $this->carta->update(['precio_referencia' => 3500]);
        $this->oficio = Producto::where('codigo', 'PAP-OFICIO')->first();
        $this->finanzas = Departamento::where('nombre', 'Finanzas')->first();
        $this->rrhh = Departamento::where('nombre', 'Recursos Humanos')->first();

        $s = app(InventarioService::class);
        $s->registrarEntrada(['fecha' => Carbon::parse('2026-09-01'), 'tipo_documento' => 'Factura', 'entregado_por_nombre' => 'Pedro Soto'], [
            ['producto_id' => $this->carta->id, 'cantidad' => 300, 'precio_unitario' => 3500],
            ['producto_id' => $this->oficio->id, 'cantidad' => 100, 'precio_unitario' => null],
        ], $this->usuario);

        // Noviembre
        $this->entregar($this->finanzas, '2026-11-03', [[$this->carta, 10], [$this->oficio, 4]]);
        $this->entregar($this->finanzas, '2026-11-15', [[$this->carta, 6]]);
        $this->entregar($this->rrhh, '2026-11-10', [[$this->oficio, 20]]);
        $anulada = $this->entregar($this->rrhh, '2026-11-11', [[$this->carta, 50]]);
        $s->anularSalida($anulada, 'Entrega duplicada por error', $this->usuario);
        // Octubre (mes anterior)
        $this->entregar($this->finanzas, '2026-10-20', [[$this->carta, 8]]);
    }

    private function entregar(Departamento $depto, string $fecha, array $items): Salida
    {
        $receptor = Receptor::firstOrCreate(['nombre' => "Receptor {$depto->nombre}"], ['departamento_id' => $depto->id]);

        return app(InventarioService::class)->registrarSalida([
            'fecha' => Carbon::parse($fecha.' 10:00'), 'departamento_id' => $depto->id, 'receptor_id' => $receptor->id,
            'recibido_por_nombre' => $receptor->nombre,
        ], collect($items)->map(fn ($i) => ['producto_id' => $i[0]->id, 'cantidad' => $i[1]])->all(), $this->usuario);
    }

    public function test_calcula_lo_entregado_a_cada_departamento_sin_actas_anuladas(): void
    {
        $informe = app(InformeMensual::class)->generar(Carbon::parse('2026-11-01'));

        $this->assertSame(3, $informe->totales->actas);
        $this->assertSame(40, $informe->totales->unidades); // 10 + 4 + 6 + 20 (la anulada de 50 no cuenta)
        $this->assertEqualsWithDelta(56000, $informe->totales->valor, 0.01); // 16 × 3.500
        $this->assertSame(24, $informe->totales->unidades_sin_precio);
        $this->assertSame(1, $informe->anuladas);
        $this->assertSame(['AE-2026-0004'], $informe->actasAnuladas->pluck('folio')->all());

        // Mes anterior para comparar
        $this->assertSame(1, $informe->anterior->actas);
        $this->assertSame(8, $informe->anterior->unidades);

        // Finanzas = 10 + 4 + 6 = 20 y RRHH = 20: empate en unidades, se ordena alfabéticamente
        $this->assertSame(['Finanzas', 'Recursos Humanos'], $informe->departamentos->map(fn ($d) => $d->departamento->nombre)->all());

        $finanzas = $informe->departamentos[0];
        $this->assertCount(2, $finanzas->actas);
        $this->assertSame([16, 4], $finanzas->productos->pluck('cantidad')->all()); // carta 10+6, oficio 4
        $this->assertSame('PAP-CARTA', $finanzas->productos[0]->producto->codigo);
        // Actas con que se entregó cada producto
        $this->assertSame(['AE-2026-0001', 'AE-2026-0002'], $finanzas->productos[0]->folios); // carta en ambas
        $this->assertSame(['AE-2026-0001'], $finanzas->productos[1]->folios);                 // oficio solo en la primera

        $rrhh = $informe->departamentos[1];
        $this->assertCount(1, $rrhh->actas); // la anulada no aparece
        $this->assertSame(['PAP-OFICIO'], $rrhh->productos->map(fn ($p) => $p->producto->codigo)->all());
    }

    public function test_pantalla_del_informe(): void
    {
        $this->get(route('reportes.mensual', ['mes' => '2026-11']))
            ->assertOk()
            ->assertSee('Informe de')
            ->assertSee('Noviembre 2026')
            ->assertSee('Insumos entregados a cada centro de costo')
            ->assertSee('Consumo por departamento')
            ->assertSee('Administración Central')
            ->assertSee('Recursos Humanos')
            ->assertSee('Resma papel carta 75 g (500 hojas)')
            ->assertSee('AE-2026-0001')
            ->assertSee('Actas anuladas en el mes (1)')
            ->assertSee('Movimiento de stock del mes')
            ->assertSee('AE-2026-0004') // anulada: aparece en su sección, no en los totales
            ->assertSee('Entrega duplicada por error')
            ->assertSee('Octubre 2026') // en el selector de meses
            ->assertSee('Entregado con acta(s)', false)
            ->assertDontSee('Valor estimado');

        // Por defecto, el mes actual
        $this->get(route('reportes.mensual'))->assertOk()->assertSee('Noviembre 2026');

        // Mes sin entregas
        $this->get(route('reportes.mensual', ['mes' => '2026-09']))->assertOk()->assertSee('No hubo entregas a centros de costo');

        // Mes futuro o formato inválido
        $this->get(route('reportes.mensual', ['mes' => '2026-12']))->assertSessionHasErrors('mes');
        $this->get(route('reportes.mensual', ['mes' => 'noviembre']))->assertSessionHasErrors('mes');
    }

    public function test_pdf_del_informe(): void
    {
        $r = $this->get(route('reportes.mensual', ['mes' => '2026-11', 'formato' => 'pdf']))->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $r->getContent());

        $this->get(route('reportes.mensual', ['mes' => '2026-11', 'formato' => 'pdf', 'descargar' => 1]))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=informe-consumo-2026-11.pdf');

        // Contenido de la plantilla
        $informe = app(InformeMensual::class)->generar(Carbon::parse('2026-11-01'));
        $html = view('pdf.informe-mensual', ['informe' => $informe, 'usuario' => $this->usuario])->render();
        foreach (['INFORME MENSUAL DE CONSUMO DE INSUMOS', 'Noviembre 2026', 'Período', '1. Resumen del mes',
            '2. Consumo por departamento', '3. Consumo por centro de costo', '4. Insumos entregados a cada centro de costo', 'Finanzas', 'Recursos Humanos', 'AE-2026-0001',
            'Elaborado por', 'Juan Bodega', 'Encargado de Bodega', '6. Solicitudes de insumos', '7. Movimiento de stock del mes', '8. Actas anuladas en el mes',
            'AE-2026-0004', 'Entrega duplicada por error', 'Actas anuladas en el mes:', 'Stock al cierre del mes:'] as $texto) {
            $this->assertStringContainsString($texto, $html);
        }
        // La anulada no se suma en las secciones de consumo (2 a 4)
        $consumo = substr($html, 0, strpos($html, '8. Actas anuladas en el mes'));
        $this->assertStringNotContainsString('AE-2026-0004', $consumo);
        $this->assertStringContainsString('Entregado con acta(s)', $html);
        $this->assertStringContainsString('AE-2026-0001, AE-2026-0002', $html); // carta de Finanzas
        // Sin valor estimado
        $this->assertStringNotContainsString('Valor', $html);
        $this->assertStringNotContainsString('$ ', $html);
    }

    public function test_excel_del_informe(): void
    {
        $r = $this->get(route('reportes.mensual', ['mes' => '2026-11', 'formato' => 'excel']))->assertOk();
        $archivo = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($archivo, $r->streamedContent());
        $libro = IOFactory::load($archivo);
        unlink($archivo);

        $this->assertSame(['Resumen', 'Por departamento', 'Por centro de costo', 'Por producto', 'Actas', 'Solicitudes', 'Por entregar', 'Stock', 'Anuladas'], $libro->getSheetNames());
        $anuladas = $libro->getSheetByName('Anuladas')->toArray(null, true, false, false);
        $fila = collect($anuladas)->firstWhere(0, 'AE-2026-0004');
        $this->assertSame(['Este mes (no suma)', 'Recursos Humanos', 50, 'Entrega duplicada por error'], [$fila[2], $fila[3], $fila[7], $fila[10]]);

        // Hoja de stock: carta 292 al inicio, −16 entregadas, 276 al cierre
        $stock = $libro->getSheetByName('Stock')->toArray(null, true, false, false);
        $carta = collect($stock)->firstWhere(0, 'PAP-CARTA');
        $this->assertSame([292, 0, 16, 276, 'OK'], [$carta[4], $carta[5], $carta[6], $carta[7], $carta[9]]);

        $filas = $libro->getSheetByName('Por centro de costo')->toArray(null, true, false, false);
        $inicio = collect($filas)->search(fn ($f) => $f[0] === 'Centro de costo');
        $datos = array_slice($filas, $inicio + 1);
        $this->assertSame(['Finanzas', 'PAP-CARTA', 16, 'AE-2026-0001, AE-2026-0002'], [$datos[0][0], $datos[0][1], $datos[0][5], $datos[0][6]]);
        $this->assertSame(['Recursos Humanos', 'PAP-OFICIO', 20], [$datos[2][0], $datos[2][1], $datos[2][5]]);
    }

    public function test_consumo_agrupado_por_departamento(): void
    {
        // En el catálogo de prueba, Finanzas y Recursos Humanos son centros de costo del departamento "Administración Central"
        $otro = \App\Models\Area::where('nombre', 'Salud')->firstOrFail();
        $this->rrhh->update(['area_id' => $otro->id]);

        $informe = app(InformeMensual::class)->generar(Carbon::parse('2026-11-01'));
        $grupos = $informe->porDepartamento->map(fn ($g) => [
            $g->departamento->nombre, $g->actas, $g->unidades, $g->centros->map(fn ($c) => $c->departamento->nombre)->all(),
        ])->all();
        // Empate en unidades (20 y 20): orden alfabético
        $this->assertSame([
            ['Administración Central', 2, 20, ['Finanzas']],
            ['Salud', 1, 20, ['Recursos Humanos']],
        ], $grupos);
        $this->assertSame($informe->totales->unidades, $informe->porDepartamento->sum('unidades'));

        $libro = IOFactory::load($this->guardarExcel(route('reportes.mensual', ['mes' => '2026-11', 'formato' => 'excel'])));
        $filas = collect($libro->getSheetByName('Por departamento')->toArray(null, true, false, false));
        $this->assertSame(['Salud', 'Recursos Humanos', 1, 20], array_slice($filas->firstWhere(1, 'Recursos Humanos'), 0, 4));
    }

    private function guardarExcel(string $url): string
    {
        $archivo = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($archivo, $this->get($url)->assertOk()->streamedContent());

        return $archivo;
    }

    public function test_stock_del_mes_desde_el_kardex(): void
    {
        $informe = app(InformeMensual::class)->generar(Carbon::parse('2026-11-01'));
        $stock = $informe->stock->keyBy(fn ($s) => $s->producto->codigo);

        // Carta: 300 (sept) − 8 (oct) = 292 al inicio; noviembre: 10 + 6 + 50 − 50 anulada = 16 → 276
        $this->assertSame([292, 0, 16, 276], [$stock['PAP-CARTA']->inicial, $stock['PAP-CARTA']->ingresos, $stock['PAP-CARTA']->entregas, $stock['PAP-CARTA']->cierre]);
        // Oficio: 100 al inicio; noviembre: 4 + 20 = 24 → 76
        $this->assertSame([100, 0, 24, 76], [$stock['PAP-OFICIO']->inicial, $stock['PAP-OFICIO']->ingresos, $stock['PAP-OFICIO']->entregas, $stock['PAP-OFICIO']->cierre]);
        // Opalina sin movimientos: 0 y agotada (mínimo 5)
        $this->assertSame([0, 'agotado'], [$stock['PAP-OPALINA']->cierre, $stock['PAP-OPALINA']->estado]);

        // Cuadra con el stock real (no hubo movimientos después de noviembre)
        foreach ($informe->stock as $s) {
            $this->assertSame($s->producto->fresh()->stock_actual, $s->cierre, $s->producto->codigo);
            $this->assertSame($s->inicial + $s->ingresos - $s->entregas, $s->cierre);
        }

        // Octubre: el cierre de octubre es el inicio de noviembre
        $octubre = app(InformeMensual::class)->generar(Carbon::parse('2026-10-01'))->stock->keyBy(fn ($s) => $s->producto->codigo);
        $this->assertSame([300, 0, 8, 292], [$octubre['PAP-CARTA']->inicial, $octubre['PAP-CARTA']->ingresos, $octubre['PAP-CARTA']->entregas, $octubre['PAP-CARTA']->cierre]);
    }

    /** Un acta de noviembre anulada en diciembre: el informe de noviembre no cambia y la anulación va en diciembre. */
    public function test_anulacion_en_mes_posterior_no_cambia_el_informe_ya_enviado(): void
    {
        $servicio = app(InformeMensual::class);
        $resumen = fn ($i) => [
            $i->totales->actas, $i->totales->unidades, $i->anuladas,
            $i->departamentos->map(fn ($d) => [$d->departamento->nombre, $d->unidades, $d->actas->pluck('folio')->all()])->all(),
            $i->stock->map(fn ($s) => [$s->producto->codigo, $s->inicial, $s->ingresos, $s->entregas, $s->cierre])->all(),
        ];
        $noviembreAntes = $resumen($servicio->generar(Carbon::parse('2026-11-01')));

        // 3 de diciembre: un administrador anula AE-2026-0001 (Finanzas, 03-11: carta 10 + oficio 4)
        $this->travelTo(Carbon::parse('2026-12-03 09:00'));
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('salidas.anular', Salida::where('folio', 'AE-2026-0001')->first()), ['motivo_anulacion' => 'Se registró en el departamento equivocado'])
            ->assertSessionHas('success');

        // Noviembre: idéntico
        $this->assertSame($noviembreAntes, $resumen($servicio->generar(Carbon::parse('2026-11-01'))));

        // Diciembre: la anulación aparece y se descuenta del consumo
        $diciembre = $servicio->generar(Carbon::parse('2026-12-01'));
        $this->assertSame(['AE-2026-0001'], $diciembre->actasAnuladas->pluck('folio')->all());
        $this->assertTrue($diciembre->actasAnuladas->first()->de_mes_anterior);
        $this->assertSame([0, 14, -14], [$diciembre->totales->unidades, $diciembre->totales->devuelto_meses_anteriores, $diciembre->totales->consumo_neto]);
        $carta = $diciembre->stock->first(fn ($s) => $s->producto->codigo === 'PAP-CARTA');
        $this->assertSame([276, -10, 286], [$carta->inicial, $carta->entregas, $carta->cierre]);
        $this->assertSame(286, $this->carta->fresh()->stock_actual);

        $this->get(route('reportes.mensual', ['mes' => '2026-12']))->assertOk()
            ->assertSee('se anularon actas de meses anteriores')->assertSee('Mes anterior: se descuenta');
        $this->get(route('reportes.mensual', ['mes' => '2026-11']))->assertOk()
            ->assertSee('anulada el 03-12-2026; se informa en ese mes');
    }

    public function test_solo_un_administrador_anula_actas_de_meses_anteriores(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 09:00'));
        $deNoviembre = Salida::where('folio', 'AE-2026-0002')->first();

        // Bodeguero: no puede (ni ve el botón)
        $this->actingAs(User::factory()->create());
        $this->get(route('salidas.show', $deNoviembre))->assertSee('Solo un <strong>administrador</strong> puede anularla', false)
            ->assertDontSee('Confirmar anulación');
        $this->post(route('salidas.anular', $deNoviembre), ['motivo_anulacion' => 'Intento de anulación tardía'])
            ->assertSessionHas('error');
        $this->assertFalse($deNoviembre->fresh()->estaAnulada());

        // Bodeguero: sí puede anular una del mes en curso
        $deDiciembre = $this->entregar($this->finanzas, '2026-12-02', [[$this->carta, 1]]);
        $this->post(route('salidas.anular', $deDiciembre), ['motivo_anulacion' => 'Error de digitación'])->assertSessionHas('success');

        // Administrador: puede, con advertencia
        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('salidas.show', $deNoviembre))->assertSee('mes ya informado')->assertSee('Confirmar anulación');
        $this->post(route('salidas.anular', $deNoviembre), ['motivo_anulacion' => 'Corrección autorizada'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'aparecerá en el informe mensual de diciembre'));
        $this->assertTrue($deNoviembre->fresh()->estaAnulada());
    }

    public function test_pestana_en_reportes(): void
    {
        $this->get(route('reportes.consumo'))->assertSee(route('reportes.mensual'));
    }
}
