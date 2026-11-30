<?php

namespace Tests\Feature;

use App\Models\Departamento;
use App\Models\Entrada;
use App\Models\Movimiento;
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
 * Paso 5: acta firmada (escaneo) y anulación con reversión de stock.
 */
class ActasTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;
    private Producto $carta;
    private Producto $oficio;
    private Departamento $depto;
    private Receptor $receptor;
    private Entrada $entrada;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(\Database\Seeders\CatalogoInicialSeeder::class);
        $this->usuario = User::factory()->create(['rut' => '11.111.111-1', 'cargo' => 'Encargado de Bodega']);
        $this->actingAs($this->usuario);

        $this->carta = Producto::where('codigo', 'PAP-CARTA')->first();
        $this->oficio = Producto::where('codigo', 'PAP-OFICIO')->first();

        // Stock inicial: 50 carta, 20 oficio
        $this->entrada = app(InventarioService::class)->registrarEntrada([
            'fecha' => now()->subDay(), 'tipo_documento' => 'Factura', 'entregado_por_nombre' => 'Pedro Soto',
        ], [
            ['producto_id' => $this->carta->id, 'cantidad' => 50, 'precio_unitario' => null],
            ['producto_id' => $this->oficio->id, 'cantidad' => 20, 'precio_unitario' => null],
        ], $this->usuario);

        $this->depto = Departamento::where('nombre', 'Finanzas')->first();
        $this->receptor = Receptor::create(['nombre' => 'María González', 'departamento_id' => $this->depto->id]);
    }

    private function salida(int $carta = 10, int $oficio = 5): Salida
    {
        return app(InventarioService::class)->registrarSalida([
            'fecha' => now()->subHour(),
            'departamento_id' => $this->depto->id,
            'receptor_id' => $this->receptor->id,
            'recibido_por_nombre' => $this->receptor->nombre,
        ], [
            ['producto_id' => $this->carta->id, 'cantidad' => $carta],
            ['producto_id' => $this->oficio->id, 'cantidad' => $oficio],
        ], $this->usuario);
    }

    public function test_sube_acta_firmada_y_cambia_estado(): void
    {
        $this->post(route('entradas.firmada.store', $this->entrada), [
            'archivo' => UploadedFile::fake()->create('escaneo.pdf', 300, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $entrada = $this->entrada->fresh();
        $this->assertSame('firmada', $entrada->estado);
        Storage::disk('local')->assertExists($entrada->archivo_firmado);
        $this->assertStringStartsWith('actas-firmadas/entradas/', $entrada->archivo_firmado);

        $this->get(route('entradas.firmada', $entrada))->assertOk();
        $this->get(route('entradas.show', $entrada))->assertOk()->assertSee('Ver escaneo')->assertSee('Reemplazar escaneo');

        // Reemplazar: se borra el archivo anterior
        $anterior = $entrada->archivo_firmado;
        $this->travel(2)->seconds();
        $this->post(route('entradas.firmada.store', $entrada), [
            'archivo' => UploadedFile::fake()->image('escaneo.jpg'),
        ])->assertSessionHasNoErrors();

        Storage::disk('local')->assertMissing($anterior);
        Storage::disk('local')->assertExists($entrada->fresh()->archivo_firmado);
    }

    public function test_sube_firmada_en_salida_y_valida_tipo_de_archivo(): void
    {
        $salida = $this->salida();

        $this->post(route('salidas.firmada.store', $salida), [
            'archivo' => UploadedFile::fake()->create('virus.exe', 10),
        ])->assertSessionHasErrors('archivo');
        $this->assertSame('pendiente_firma', $salida->fresh()->estado);

        $this->post(route('salidas.firmada.store', $salida), [
            'archivo' => UploadedFile::fake()->create('acta.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertSame('firmada', $salida->fresh()->estado);
    }

    public function test_sin_escaneo_devuelve_404(): void
    {
        $this->get(route('entradas.firmada', $this->entrada))->assertNotFound();
    }

    public function test_anula_salida_devuelve_stock_y_registra_kardex(): void
    {
        $salida = $this->salida(10, 5);
        $this->assertSame(40, $this->carta->fresh()->stock_actual);

        $this->post(route('salidas.anular', $salida), ['motivo_anulacion' => 'Se registró en el departamento equivocado'])
            ->assertRedirect()->assertSessionHas('success');

        $salida->refresh();
        $this->assertSame('anulada', $salida->estado);
        $this->assertSame($this->usuario->id, $salida->anulada_por);
        $this->assertNotNull($salida->anulada_at);
        $this->assertSame('Se registró en el departamento equivocado', $salida->motivo_anulacion);

        $this->assertSame(50, $this->carta->fresh()->stock_actual);
        $this->assertSame(20, $this->oficio->fresh()->stock_actual);

        // Los movimientos originales se conservan y se agregan los de anulación
        $movs = $salida->movimientos()->orderBy('id')->get();
        $this->assertSame(['salida', 'salida', 'anulacion', 'anulacion'], $movs->pluck('tipo')->all());
        $anulCarta = $movs->where('tipo', 'anulacion')->firstWhere('producto_id', $this->carta->id);
        $this->assertSame(10, $anulCarta->cantidad);
        $this->assertSame(40, $anulCarta->stock_anterior);
        $this->assertSame(50, $anulCarta->stock_posterior);
        $this->assertSame($this->depto->id, $anulCarta->departamento_id);

        // Detalle y PDF muestran la anulación
        $this->get(route('salidas.show', $salida))->assertOk()->assertSee('Acta anulada')->assertSee('departamento equivocado')
            ->assertDontSee('Confirmar anulación');
        $this->get(route('salidas.acta', $salida))->assertOk();

        // El acta PDF incluye fecha, responsable y motivo de la anulación
        $html = view('pdf.acta-entrega', ['salida' => $salida->load(['detalles.producto', 'departamento', 'usuario', 'anuladaPor'])])->render();
        $this->assertStringContainsString('Acta anulada', $html);
        $this->assertStringContainsString('Se registró en el departamento equivocado', $html);
        $this->assertStringContainsString($this->usuario->name, $html);
        $this->assertStringContainsString($salida->anulada_at->format('d-m-Y H:i'), $html);
    }

    public function test_anula_entrada_descuenta_stock(): void
    {
        $this->post(route('entradas.anular', $this->entrada), ['motivo_anulacion' => 'Factura ingresada dos veces'])
            ->assertSessionHas('success');

        $this->assertSame('anulada', $this->entrada->fresh()->estado);
        $this->assertSame(0, $this->carta->fresh()->stock_actual);
        $this->assertSame(0, $this->oficio->fresh()->stock_actual);
        $this->assertSame(2, Movimiento::where('tipo', 'anulacion')->where('cantidad', '<', 0)->count());
    }

    public function test_no_anula_entrada_si_el_stock_ya_se_entrego(): void
    {
        $this->salida(10, 1); // quedan 40 carta, 19 oficio

        $this->post(route('entradas.anular', $this->entrada), ['motivo_anulacion' => 'Factura ingresada dos veces'])
            ->assertSessionHas('error');

        $this->assertSame('pendiente_firma', $this->entrada->fresh()->estado);
        $this->assertSame(40, $this->carta->fresh()->stock_actual);
        $this->assertSame(19, $this->oficio->fresh()->stock_actual);
        $this->assertSame(0, Movimiento::where('tipo', 'anulacion')->count());
    }

    public function test_motivo_obligatorio_y_no_se_anula_dos_veces(): void
    {
        $salida = $this->salida();

        $this->post(route('salidas.anular', $salida), ['motivo_anulacion' => ''])->assertSessionHasErrors('motivo_anulacion');
        $this->post(route('salidas.anular', $salida), ['motivo_anulacion' => 'corto'])->assertSessionHasErrors('motivo_anulacion');
        $this->assertSame('pendiente_firma', $salida->fresh()->estado);

        $this->post(route('salidas.anular', $salida), ['motivo_anulacion' => 'Entrega duplicada por error'])->assertSessionHas('success');
        $this->post(route('salidas.anular', $salida), ['motivo_anulacion' => 'Entrega duplicada por error'])->assertSessionHas('error');

        $this->assertSame(50, $this->carta->fresh()->stock_actual);
        $this->assertSame(2, Movimiento::where('tipo', 'anulacion')->count());
    }

    public function test_acta_firmada_se_puede_anular_pero_anulada_no_acepta_escaneo(): void
    {
        $salida = $this->salida();
        $this->post(route('salidas.firmada.store', $salida), [
            'archivo' => UploadedFile::fake()->create('acta.pdf', 100, 'application/pdf'),
        ]);

        $this->post(route('salidas.anular', $salida), ['motivo_anulacion' => 'Entrega duplicada por error'])->assertSessionHas('success');
        $salida->refresh();
        $this->assertSame('anulada', $salida->estado);
        $this->assertNotNull($salida->archivo_firmado); // el escaneo se conserva

        $archivo = $salida->archivo_firmado;
        $this->post(route('salidas.firmada.store', $salida), [
            'archivo' => UploadedFile::fake()->create('otro.pdf', 100, 'application/pdf'),
        ])->assertSessionHas('error');
        $this->assertSame('anulada', $salida->fresh()->estado);
        $this->assertSame($archivo, $salida->fresh()->archivo_firmado);
    }
}
