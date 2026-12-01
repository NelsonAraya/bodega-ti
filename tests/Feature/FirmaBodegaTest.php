<?php

namespace Tests\Feature;

use App\Models\Departamento;
use App\Models\Entrada;
use App\Models\Producto;
use App\Models\Receptor;
use App\Models\Salida;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Firma de quien emite las actas (2026-12-01): se guarda en el Perfil y se COPIA en cada acta nueva
 * de entrega y de recepción. Las actas ya emitidas no cambian.
 */
class FirmaBodegaTest extends TestCase
{
    use RefreshDatabase;

    private User $bodeguero;
    private Producto $carta;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(\Database\Seeders\CatalogoInicialSeeder::class);
        $this->bodeguero = User::factory()->create(['rut' => '11.111.111-1', 'cargo' => 'Encargado de Bodega']);
        $this->carta = Producto::where('codigo', 'PAP-CARTA')->first();
    }

    private function firmaPng(int $largo = 380): string
    {
        $img = imagecreatetruecolor(400, 160);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imageline($img, 20, 120, $largo, 40, imagecolorallocate($img, 0, 0, 0));
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }

    private function archivo(string $nombre, ?string $contenido = null): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'firma');
        if ($contenido === null) {
            imagejpeg(imagecreatetruecolor(2400, 900), $ruta);
        } else {
            file_put_contents($ruta, $contenido);
        }

        return new UploadedFile($ruta, $nombre, null, null, true);
    }

    private function registrarEntrada(): Entrada
    {
        $this->actingAs($this->bodeguero)->post(route('entradas.store'), [
            'tipo_documento' => 'Factura', 'entregado_por_nombre' => 'Pedro Soto',
            'items' => [['producto_id' => $this->carta->id, 'cantidad' => 20, 'precio_unitario' => '']],
        ])->assertSessionHasNoErrors();

        return Entrada::latest('id')->first();
    }

    private function registrarSalida(): Salida
    {
        $depto = Departamento::where('nombre', 'Finanzas')->first();
        $receptor = Receptor::firstOrCreate(['nombre' => 'María González', 'departamento_id' => $depto->id]);

        $this->actingAs($this->bodeguero)->post(route('salidas.store'), [
            'departamento_id' => $depto->id, 'receptor_id' => $receptor->id,
            'items' => [['producto_id' => $this->carta->id, 'cantidad' => 2]],
        ])->assertSessionHasNoErrors();

        return Salida::latest('id')->first();
    }

    public function test_guarda_cambia_y_borra_la_firma_del_perfil(): void
    {
        $this->actingAs($this->bodeguero)->get(route('profile.edit'))->assertOk()->assertSee('Mi firma para las actas');

        $this->post(route('profile.firma.store'), ['metodo' => 'pantalla', 'firma' => $this->firmaPng()])
            ->assertRedirect(route('profile.edit'));
        $primera = $this->bodeguero->fresh()->firma;
        Storage::disk('local')->assertExists($primera);
        $this->get(route('profile.firma'))->assertOk();

        // Subir imagen: se guarda como PNG y se achica (2400 px → 1200 px)
        $this->travel(1)->seconds();
        $this->post(route('profile.firma.store'), ['metodo' => 'foto', 'foto' => $this->archivo('firma.jpg')])->assertSessionHasNoErrors();
        $segunda = $this->bodeguero->fresh()->firma;
        $this->assertNotSame($primera, $segunda);
        Storage::disk('local')->assertMissing($primera);
        $info = getimagesizefromstring(Storage::disk('local')->get($segunda));
        $this->assertSame(IMAGETYPE_PNG, $info[2]);
        $this->assertLessThanOrEqual(1200, $info[0]);

        $this->delete(route('profile.firma.destroy'))->assertRedirect(route('profile.edit'));
        $this->assertNull($this->bodeguero->fresh()->firma);
        Storage::disk('local')->assertMissing($segunda);
    }

    public function test_firmas_falsas_se_rechazan(): void
    {
        $this->actingAs($this->bodeguero);

        $this->post(route('profile.firma.store'), ['metodo' => 'pantalla', 'firma' => 'data:image/png;base64,'.base64_encode('<?php echo 1; ?>')])
            ->assertSessionHasErrorsIn('firma', 'firma');
        $this->post(route('profile.firma.store'), ['metodo' => 'pantalla'])->assertSessionHasErrorsIn('firma', 'firma');
        $this->post(route('profile.firma.store'), ['metodo' => 'foto', 'foto' => $this->archivo('firma.jpg', '<?php system($_GET["c"]); ?>')])
            ->assertSessionHasErrorsIn('firma', 'foto');
        $this->post(route('profile.firma.store'), ['metodo' => 'foto', 'foto' => $this->archivo('firma.svg', '<svg><script>alert(1)</script></svg>')])
            ->assertSessionHasErrorsIn('firma', 'foto');

        $this->assertNull($this->bodeguero->fresh()->firma);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_solo_bodega_tiene_firma(): void
    {
        foreach ([User::factory()->consulta()->create(), User::factory()->solicitante()->create()] as $usuario) {
            $this->actingAs($usuario)->get(route('profile.edit'))->assertOk()->assertDontSee('Mi firma para las actas');
            $this->post(route('profile.firma.store'), ['metodo' => 'pantalla', 'firma' => $this->firmaPng()])->assertForbidden();
        }
        $this->post(route('profile.firma.store'))->assertForbidden();
        auth()->logout();
        $this->get(route('profile.firma'))->assertRedirect(route('login'));
    }

    public function test_actas_nuevas_llevan_copia_de_la_firma_y_no_cambian_despues(): void
    {
        // Sin firma registrada: el acta sale sin firma de bodega
        $sinFirma = $this->registrarEntrada();
        $this->assertNull($sinFirma->firma_bodega);

        $this->actingAs($this->bodeguero)->post(route('profile.firma.store'), ['metodo' => 'pantalla', 'firma' => $this->firmaPng(380)]);

        $entrada = $this->registrarEntrada();
        $salida = $this->registrarSalida();
        $copiaEntrada = Storage::disk('local')->get($entrada->firma_bodega);
        $this->assertSame(Storage::disk('local')->get($this->bodeguero->fresh()->firma), $copiaEntrada);
        $this->assertStringStartsWith('actas-firmadas/entradas/', $entrada->firma_bodega);
        $this->assertStringStartsWith('actas-firmadas/salidas/', $salida->firma_bodega);

        // Aparece en los PDF
        $htmlEntrada = view('pdf.acta-recepcion', ['entrada' => $entrada->load(['detalles.producto', 'usuario', 'proveedor'])])->render();
        $htmlSalida = view('pdf.acta-entrega', ['salida' => $salida->load(['detalles.producto', 'departamento', 'usuario'])])->render();
        $this->assertStringContainsString($entrada->firmaBodegaDataUri(), $htmlEntrada);
        $this->assertStringContainsString($salida->firmaBodegaDataUri(), $htmlSalida);

        // Cambiar o borrar la firma del Perfil no cambia las actas ya emitidas, ni agrega firma a las anteriores
        $this->travel(1)->seconds();
        $this->post(route('profile.firma.store'), ['metodo' => 'pantalla', 'firma' => $this->firmaPng(200)]);
        $this->delete(route('profile.firma.destroy'));
        $this->assertSame($copiaEntrada, Storage::disk('local')->get($entrada->fresh()->firma_bodega));
        Storage::disk('local')->assertExists($salida->fresh()->firma_bodega);
        $this->assertNull($sinFirma->fresh()->firma_bodega);
    }
}
