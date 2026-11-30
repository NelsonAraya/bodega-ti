<?php

namespace Tests\Feature;

use App\Models\Departamento;
use App\Models\Producto;
use App\Models\Receptor;
use App\Models\Salida;
use App\Models\User;
use App\Services\InventarioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

/**
 * Paso 9: exportación a Excel con los mismos filtros de cada pantalla.
 */
class ExportacionExcelTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;
    private Producto $carta;
    private Producto $oficio;
    private Departamento $finanzas;
    private Salida $anulada;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-20 12:00'));
        $this->seed(\Database\Seeders\CatalogoInicialSeeder::class);
        $this->usuario = User::factory()->admin()->create(['name' => 'Juan Bodega']);
        $this->actingAs($this->usuario);

        $this->carta = Producto::where('codigo', 'PAP-CARTA')->first();
        $this->carta->update(['precio_referencia' => 3500]);
        $this->oficio = Producto::where('codigo', 'PAP-OFICIO')->first();
        $this->finanzas = Departamento::where('nombre', 'Finanzas')->first();

        $s = app(InventarioService::class);
        $s->registrarEntrada(['fecha' => Carbon::parse('2026-11-01 09:00'), 'tipo_documento' => 'Factura', 'numero_documento' => '4521', 'entregado_por_nombre' => 'Pedro Soto'], [
            ['producto_id' => $this->carta->id, 'cantidad' => 100, 'precio_unitario' => 3500],
            ['producto_id' => $this->oficio->id, 'cantidad' => 30, 'precio_unitario' => null],
        ], $this->usuario);

        $receptor = Receptor::create(['nombre' => 'María González', 'rut' => '12.345.678-5', 'departamento_id' => $this->finanzas->id]);
        $datos = ['departamento_id' => $this->finanzas->id, 'receptor_id' => $receptor->id, 'recibido_por_nombre' => 'María González', 'recibido_por_rut' => '12345678-5'];
        $s->registrarSalida($datos + ['fecha' => Carbon::parse('2026-11-10 10:00')], [
            ['producto_id' => $this->carta->id, 'cantidad' => 30],
            ['producto_id' => $this->oficio->id, 'cantidad' => 15],
        ], $this->usuario);
        $this->anulada = $s->registrarSalida($datos + ['fecha' => Carbon::parse('2026-11-12 10:00')], [
            ['producto_id' => $this->carta->id, 'cantidad' => 5],
        ], $this->usuario);
        $s->anularSalida($this->anulada, 'Entrega duplicada por error', $this->usuario);
    }

    /** Descarga la planilla, verifica que sea un .xlsx y la abre. */
    private function excel(string $url): Spreadsheet
    {
        /** @var TestResponse $r */
        $r = $this->get($url)->assertOk();
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $r->headers->get('Content-Type'));
        $this->assertMatchesRegularExpression('/attachment; filename=".+-2026-11-20\.xlsx"/', $r->headers->get('Content-Disposition'));

        $archivo = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($archivo, $r->streamedContent());
        $libro = IOFactory::load($archivo);
        unlink($archivo);

        return $libro;
    }

    /** Busca la fila donde está el encabezado indicado en la columna A y devuelve las filas de datos siguientes. */
    private function tabla(Worksheet $hoja, string $primerEncabezado): array
    {
        $filas = $hoja->toArray(null, true, false, false);
        $inicio = collect($filas)->search(fn ($f) => $f[0] === $primerEncabezado);
        $this->assertNotFalse($inicio, "No se encontró el encabezado {$primerEncabezado}");

        return array_slice($filas, $inicio + 1);
    }

    private function textoHoja(Worksheet $hoja): string
    {
        return collect($hoja->toArray(null, false, false, false))->flatten()->filter()->implode(' | ');
    }

    public function test_kardex_de_producto(): void
    {
        $libro = $this->excel(route('kardex.productos', ['producto_id' => $this->carta->id, 'formato' => 'excel']));
        $hoja = $libro->getSheet(0);

        $this->assertSame('Kardex', $hoja->getTitle());
        $texto = $this->textoHoja($hoja);
        $this->assertStringContainsString('Kardex de producto', $texto);
        $this->assertStringContainsString('PAP-CARTA', $texto);
        $this->assertStringContainsString('todo el historial', $texto);

        $filas = $this->tabla($hoja, 'Fecha');
        // entrada +100, salida −30, salida −5, anulación +5, total
        $this->assertSame(['Entrada', 'Salida', 'Salida', 'Anulación', null], array_column($filas, 1));
        $this->assertSame([100, 70, 65, 70], array_slice(array_column($filas, 7), 0, 4));
        $this->assertSame('TOTAL', $filas[4][0]);
        $this->assertEquals(-5, $filas[3][6]);  // la anulación descuenta en la columna Egreso (la 4 es Solicitud)
        $this->assertNull($filas[3][5]);
        $this->assertEquals(100, $filas[4][5]); // ingresos: solo lo que realmente ingresó
        $this->assertEquals(30, $filas[4][6]);  // egresos: 30 + 5 − 5 anulada
        $this->assertEquals(70, $filas[4][7]);  // saldo final

        // La fecha se guarda como fecha de Excel, no como texto
        $this->assertTrue(\PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($hoja->getCell('A'.($hoja->getHighestRow() - 4))));
    }

    public function test_kardex_listados_y_departamento(): void
    {
        $filas = $this->tabla($this->excel(route('kardex.productos', ['q' => 'resma', 'formato' => 'excel']))->getSheet(0), 'Código');
        $this->assertSame(['PAP-CARTA', 'PAP-OFICIO'], array_column($filas, 0));

        $filas = $this->tabla($this->excel(route('kardex.departamentos', ['formato' => 'excel']))->getSheet(0), 'Centro de costo');
        $this->assertSame('Finanzas', $filas[0][0]);
        $this->assertEquals(45, $filas[0][5]); // neto: 30 + 15 (la anulada se compensa)

        $libro = $this->excel(route('kardex.departamentos', ['departamento_id' => $this->finanzas->id, 'formato' => 'excel']));
        $this->assertSame(['Por producto', 'Detalle'], $libro->getSheetNames());
        $detalle = $this->tabla($libro->getSheetByName('Detalle'), 'Fecha');
        $this->assertCount(5, $detalle); // 3 salidas + 1 anulación + total
        $this->assertStringContainsString('María González', $this->textoHoja($libro->getSheetByName('Detalle')));
    }

    public function test_reporte_de_consumo_con_tres_hojas_y_filtros(): void
    {
        $libro = $this->excel(route('reportes.consumo', ['periodo' => 'mes_actual', 'formato' => 'excel']));
        $this->assertSame(['Por centro de costo', 'Por mes', 'Por producto'], $libro->getSheetNames());

        $texto = $this->textoHoja($libro->getSheet(0));
        $this->assertStringContainsString('Período: 01-11-2026 al 20-11-2026 (Este mes)', $texto);

        $deptos = $this->tabla($libro->getSheet(0), '#');
        $this->assertSame('Finanzas', $deptos[0][1]);
        $this->assertEquals(45, $deptos[0][4]);
        $this->assertEquals(105000, $deptos[0][6]); // 30 × 3.500

        $productos = $this->tabla($libro->getSheet(2), '#');
        $this->assertSame(['PAP-CARTA', 'PAP-OFICIO', null], array_column($productos, 1));

        // Con filtro de producto
        $libro = $this->excel(route('reportes.consumo', ['producto_id' => $this->oficio->id, 'formato' => 'excel']));
        $this->assertStringContainsString('Producto: Resma papel oficio', $this->textoHoja($libro->getSheet(0)));
        $this->assertEquals(15, $this->tabla($libro->getSheet(0), '#')[0][4]);
    }

    public function test_proyeccion_y_reposicion(): void
    {
        $filas = $this->tabla($this->excel(route('reportes.proyeccion', ['formato' => 'excel']))->getSheet(0), 'Cobertura');
        $this->assertContains('Agotado', array_column($filas, 0));

        // Oficio queda con 15 (mínimo 20) → en reposición
        $hoja = $this->excel(route('alertas.stock', ['formato' => 'excel']))->getSheet(0);
        $filas = $this->tabla($hoja, 'Estado');
        $oficio = collect($filas)->firstWhere(1, 'PAP-OFICIO');
        $this->assertSame('Bajo mínimo', $oficio[0]);
        $this->assertEquals(5, $oficio[8]); // faltan 5
        $this->assertEquals(15, $oficio[9]); // consumo 90 días
    }

    public function test_listados_de_entradas_y_salidas(): void
    {
        $libro = $this->excel(route('entradas.index', ['formato' => 'excel']));
        $this->assertSame(['Actas de recepción', 'Detalle productos'], $libro->getSheetNames());
        $actas = $this->tabla($libro->getSheet(0), 'Folio');
        $this->assertSame('AR-2026-0001', $actas[0][0]);
        $this->assertSame('Factura N° 4521', $actas[0][4]);
        $this->assertCount(2, $this->tabla($libro->getSheet(1), 'Folio')); // 2 productos (sin fila de totales)

        $libro = $this->excel(route('salidas.index', ['formato' => 'excel']));
        $actas = $this->tabla($libro->getSheet(0), 'Folio');
        $this->assertSame(['AE-2026-0002', 'AE-2026-0001', 'TOTAL'], array_column($actas, 0));
        $this->assertSame('Anulada', $actas[0][2]);
        $this->assertSame('Entrega duplicada por error', $actas[0][13]);
        $this->assertSame('12.345.678-5', $actas[1][5]); // RUT como texto formateado
        $this->assertEquals(45, $actas[2][11]); // total solo de actas vigentes

        // Filtro por estado
        $actas = $this->tabla($this->excel(route('salidas.index', ['estado' => 'anulada', 'formato' => 'excel']))->getSheet(0), 'Folio');
        $this->assertSame(['AE-2026-0002', 'TOTAL'], array_column($actas, 0));
    }

    public function test_botones_en_pantallas(): void
    {
        foreach ([
            route('kardex.productos'), route('kardex.departamentos'), route('reportes.consumo'),
            route('reportes.proyeccion'), route('alertas.stock'), route('entradas.index'), route('salidas.index'),
        ] as $url) {
            $this->get($url)->assertOk()->assertSee('Exportar a Excel')->assertSee('formato=excel', false);
        }
    }

    public function test_sin_datos_genera_planilla_con_aviso(): void
    {
        $hoja = $this->excel(route('salidas.index', ['desde' => '2020-01-01', 'hasta' => '2020-01-31', 'formato' => 'excel']))->getSheet(0);
        $this->assertStringContainsString('Sin registros para los filtros aplicados', $this->textoHoja($hoja));
    }
}
