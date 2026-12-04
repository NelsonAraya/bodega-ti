<?php

namespace Tests\Feature;

use App\Models\Departamento;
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
 * Firma del acta de entrega desde el celular con código QR (2026-12-01):
 * enlace firmado, de un solo uso y con vencimiento; RUT obligatorio; firma con el dedo o foto.
 */
class FirmaQrTest extends TestCase
{
    use RefreshDatabase;

    private const RUT = '12.345.678-5';

    private User $usuario;
    private Producto $carta;
    private Departamento $depto;
    private Receptor $receptor;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(\Database\Seeders\CatalogoInicialSeeder::class);
        $this->usuario = User::factory()->create(['rut' => '11.111.111-1', 'cargo' => 'Encargado de Bodega']);

        $this->carta = Producto::where('codigo', 'PAP-CARTA')->first();
        app(InventarioService::class)->registrarEntrada([
            'fecha' => now(), 'tipo_documento' => 'Factura', 'entregado_por_nombre' => 'Pedro Soto',
        ], [['producto_id' => $this->carta->id, 'cantidad' => 50, 'precio_unitario' => null]], $this->usuario);

        $this->depto = Departamento::where('nombre', 'Finanzas')->first();
        $this->receptor = Receptor::create(['nombre' => 'María González', 'rut' => self::RUT, 'departamento_id' => $this->depto->id]);
    }

    /** Registra una salida por la pantalla (como la bodega), que genera el QR. */
    private function salidaPorPantalla(?Receptor $receptor = null): Salida
    {
        $this->actingAs($this->usuario)->post(route('salidas.store'), [
            'departamento_id' => $this->depto->id,
            'receptor_id' => ($receptor ?? $this->receptor)->id,
            'items' => [['producto_id' => $this->carta->id, 'cantidad' => 5]],
        ])->assertSessionHasNoErrors();

        auth()->logout();

        return Salida::latest('id')->first();
    }

    /** Firma PNG real hecha con GD (como la que envía el celular). */
    private function firmaPng(): string
    {
        $img = imagecreatetruecolor(400, 160);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imageline($img, 20, 120, 380, 40, imagecolorallocate($img, 0, 0, 0));
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }

    private function fotoReal(?string $contenido = null, string $nombre = 'foto.jpg'): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'foto');
        if ($contenido === null) {
            $img = imagecreatetruecolor(600, 800);
            imagejpeg($img, $ruta);
        } else {
            file_put_contents($ruta, $contenido);
        }

        return new UploadedFile($ruta, $nombre, null, null, true);
    }

    public function test_al_registrar_la_salida_se_genera_el_qr_de_48_horas(): void
    {
        $salida = $this->salidaPorPantalla();

        $this->assertTrue($salida->qrVigente());
        $this->assertEqualsWithDelta(now()->addHours(48)->timestamp, $salida->firma_qr_expira_at->timestamp, 5);
        $this->assertStringContainsString('/firmar/acta-entrega/'.$salida->id.'?expires=', $salida->urlFirma());

        // La bodega ve el QR; el PDF lo trae impreso
        $this->actingAs($this->usuario)->get(route('salidas.show', $salida))->assertOk()->assertSee('Firmar desde el celular')->assertSee('data:image/png;base64', false);
        $html = view('pdf.acta-entrega', ['salida' => $salida->load(['detalles.producto', 'departamento', 'usuario'])])->render();
        $this->assertStringContainsString('Prefiere firmar desde su celular', $html);
    }

    public function test_receptor_sin_rut_no_tiene_qr(): void
    {
        $sinRut = Receptor::create(['nombre' => 'Juan Pérez', 'departamento_id' => $this->depto->id]);
        $salida = $this->salidaPorPantalla($sinRut);

        $this->assertNull($salida->firma_qr_expira_at);
        $this->assertFalse($salida->admiteFirmaQr());
        $this->actingAs($this->usuario)->get(route('salidas.show', $salida))->assertSee('no tiene RUT registrado');
    }

    public function test_firma_con_el_dedo_sin_sesion(): void
    {
        $salida = $this->salidaPorPantalla();
        $url = $salida->urlFirma();

        $this->get($url)->assertOk()->assertSee($salida->folio)->assertSee('Firme aquí con el dedo')->assertDontSee('Stock');

        $this->post($url, ['rut' => '12345678-5', 'metodo' => 'pantalla', 'firma' => $this->firmaPng(), 'conforme' => '1'])
            ->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('¡Acta firmada!');

        $salida->refresh();
        $this->assertSame('firmada', $salida->estado);
        $this->assertSame('pantalla', $salida->firma_metodo);
        $this->assertSame('12345678-5', $salida->firma_rut);
        $this->assertNotNull($salida->firmada_at);
        $this->assertNotNull($salida->firma_ip);
        $this->assertNull($salida->firma_qr_expira_at, 'el QR sirve una sola vez');
        Storage::disk('local')->assertExists($salida->firma_imagen);
        $this->assertStringStartsWith('actas-firmadas/salidas/', $salida->firma_imagen);

        // El acta PDF muestra la firma; la bodega ve quién firmó
        $html = view('pdf.acta-entrega', ['salida' => $salida->load(['detalles.producto', 'departamento', 'usuario'])])->render();
        $this->assertStringContainsString('Firmado electrónicamente', $html);
        $this->assertStringNotContainsString('Prefiere firmar desde su celular', $html);
        $this->actingAs($this->usuario)->get(route('salidas.show', $salida))->assertSee('Firmada desde el celular');
        $this->get(route('salidas.estado', $salida))->assertJson(['estado' => 'firmada']);
    }

    public function test_firma_con_foto_del_acta(): void
    {
        $salida = $this->salidaPorPantalla();

        $this->post($salida->urlFirma(), ['rut' => self::RUT, 'metodo' => 'foto', 'foto' => $this->fotoReal(), 'conforme' => '1'])
            ->assertSessionHasNoErrors();

        $salida->refresh();
        $this->assertSame('firmada', $salida->estado);
        $this->assertSame('foto', $salida->firma_metodo);
        $this->assertNull($salida->firma_imagen);
        Storage::disk('local')->assertExists($salida->archivo_firmado);
        $this->assertStringEndsWith('.jpg', $salida->archivo_firmado);
    }

    public function test_rut_incorrecto_no_firma(): void
    {
        $salida = $this->salidaPorPantalla();

        $this->post($salida->urlFirma(), ['rut' => '11.111.111-1', 'metodo' => 'pantalla', 'firma' => $this->firmaPng(), 'conforme' => '1'])
            ->assertSessionHasErrors('rut');

        $this->assertSame('pendiente_firma', $salida->fresh()->estado);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_falta_confirmar_conforme_o_firma(): void
    {
        $salida = $this->salidaPorPantalla();
        $url = $salida->urlFirma();

        $this->post($url, ['rut' => self::RUT, 'metodo' => 'pantalla', 'firma' => $this->firmaPng()])->assertSessionHasErrors('conforme');
        $this->post($url, ['rut' => self::RUT, 'metodo' => 'pantalla', 'conforme' => '1'])->assertSessionHasErrors('firma');
        $this->post($url, ['rut' => self::RUT, 'metodo' => 'foto', 'conforme' => '1'])->assertSessionHasErrors('foto');
        $this->post($url, ['rut' => self::RUT, 'metodo' => 'otro', 'conforme' => '1'])->assertSessionHasErrors('metodo');
        $this->assertSame('pendiente_firma', $salida->fresh()->estado);
    }

    public function test_firma_o_foto_falsas_se_rechazan(): void
    {
        $salida = $this->salidaPorPantalla();
        $url = $salida->urlFirma();
        $base = ['rut' => self::RUT, 'conforme' => '1'];

        $firmasFalsas = [
            'data:image/svg+xml;base64,'.base64_encode('<svg><script>alert(1)</script></svg>'),
            'data:image/png;base64,'.base64_encode('<?php system($_GET["c"]); ?>'),
            'data:image/png;base64,no-es-base64!!',
            'javascript:alert(1)',
        ];
        foreach ($firmasFalsas as $falsa) {
            $this->post($url, $base + ['metodo' => 'pantalla', 'firma' => $falsa])->assertSessionHasErrors('firma');
        }

        foreach ([
            $this->fotoReal('<?php system($_GET["c"]); ?>', 'foto.jpg'),
            $this->fotoReal('<html><script>alert(1)</script></html>', 'foto.png'),
            $this->fotoReal("%PDF-1.4\n%%EOF", 'acta.pdf'),
        ] as $foto) {
            $this->post($url, $base + ['metodo' => 'foto', 'foto' => $foto])->assertSessionHasErrors('foto');
        }

        $this->assertSame('pendiente_firma', $salida->fresh()->estado);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_enlace_manipulado_vencido_o_de_otra_acta_no_sirve(): void
    {
        $salida = $this->salidaPorPantalla();
        $otra = $this->salidaPorPantalla();
        $url = $salida->urlFirma();

        // Sin firma, firma cambiada o la firma de una acta usada en otra
        $this->get(route('firma.salida', $salida))->assertStatus(410)->assertSee('no es válido');
        $this->get($url.'0')->assertStatus(410)->assertSee('no es válido');
        $this->get(str_replace('/'.$salida->id.'?', '/'.$otra->id.'?', $url))->assertStatus(410)->assertSee('no es válido');
        $this->post(route('firma.salida.store', $salida), ['rut' => self::RUT, 'metodo' => 'pantalla', 'firma' => $this->firmaPng(), 'conforme' => '1'])
            ->assertStatus(410);

        // Vencido
        $this->travel(49)->hours();
        $this->get($url)->assertStatus(410)->assertSee('venció');
        $this->travelBack();

        $this->assertSame('pendiente_firma', $salida->fresh()->estado);
    }

    public function test_otra_persona_firma_en_representacion_con_su_nombre_y_rut(): void
    {
        $salida = $this->salidaPorPantalla();
        $url = $salida->urlFirma();
        $base = ['metodo' => 'pantalla', 'firma' => $this->firmaPng(), 'conforme' => '1', 'representacion' => '1'];

        $this->get($url)->assertOk()->assertSee('No soy María González, firmo en su nombre');

        // Sin nombre, o con un RUT inválido, no firma
        $this->post($url, $base + ['rut' => '7.654.321-6'])->assertSessionHasErrors('firmante_nombre');
        $this->post($url, $base + ['rut' => '7.654.321-0', 'firmante_nombre' => 'Juana Pérez'])->assertSessionHasErrors('rut');
        // Sin marcar «en su nombre», un RUT distinto se rechaza como antes
        $this->post($url, ['rut' => '7.654.321-6', 'metodo' => 'pantalla', 'firma' => $this->firmaPng(), 'conforme' => '1'])->assertSessionHasErrors('rut');
        $this->assertSame('pendiente_firma', $salida->fresh()->estado);

        $this->post($url, $base + ['rut' => '7.654.321-6', 'firmante_nombre' => '  juana   PÉREZ '])->assertRedirect($url);

        $salida->refresh();
        $this->assertSame('firmada', $salida->estado);
        $this->assertTrue($salida->firma_representacion);
        $this->assertSame('Juana Pérez', $salida->firma_nombre);
        $this->assertSame('7654321-6', $salida->firma_rut);
        $this->assertSame('María González', $salida->recibido_por_nombre, 'el acta sigue a nombre de quien recibe');
        $this->assertSame(1, Receptor::count(), 'quien firma en representación no se guarda como receptor');

        // La bodega y el PDF muestran quién firmó y en representación de quién
        $this->actingAs($this->usuario)->get(route('salidas.show', $salida))->assertOk()
            ->assertSee('Juana Pérez · RUT 7.654.321-6, en representación de María González');
        $html = view('pdf.acta-entrega', ['salida' => $salida->load(['detalles.producto', 'departamento', 'usuario'])])->render();
        $this->assertStringContainsString('Firmó en su representación: Juana Pérez, RUT 7.654.321-6.', $html);
    }

    public function test_si_en_representacion_escribe_el_rut_del_receptor_es_firma_normal(): void
    {
        $salida = $this->salidaPorPantalla();

        $this->post($salida->urlFirma(), ['rut' => self::RUT, 'firmante_nombre' => 'Otra', 'representacion' => '1',
            'metodo' => 'pantalla', 'firma' => $this->firmaPng(), 'conforme' => '1'])->assertSessionHasNoErrors();

        $salida->refresh();
        $this->assertSame('firmada', $salida->estado);
        $this->assertFalse($salida->firma_representacion);
        $this->assertNull($salida->firma_nombre);
    }

    public function test_generar_qr_nuevo_invalida_el_anterior(): void
    {
        $salida = $this->salidaPorPantalla();
        $anterior = $salida->urlFirma();

        $this->travel(1)->minutes();
        $this->actingAs($this->usuario)->post(route('salidas.firma-qr', $salida))->assertSessionHas('success');
        auth()->logout();

        $nueva = $salida->fresh()->urlFirma();
        $this->assertNotSame($anterior, $nueva);
        $this->get($anterior)->assertStatus(410)->assertSee('reemplazado');
        $this->get($nueva)->assertOk();
    }

    public function test_un_solo_uso_y_acta_anulada_no_se_firma(): void
    {
        $salida = $this->salidaPorPantalla();
        $url = $salida->urlFirma();
        $datos = ['rut' => self::RUT, 'metodo' => 'pantalla', 'firma' => $this->firmaPng(), 'conforme' => '1'];

        $this->post($url, $datos);
        $this->flushSession();
        $this->get($url)->assertStatus(410)->assertSee('ya está firmada');
        $this->post($url, $datos)->assertStatus(410);

        // Anulada
        $anulada = $this->salidaPorPantalla();
        $urlAnulada = $anulada->urlFirma();
        app(InventarioService::class)->anularSalida($anulada, 'Registrada por error en la prueba', $this->usuario);
        $this->get($urlAnulada)->assertStatus(410)->assertSee('fue anulada');
        $this->post($urlAnulada, $datos)->assertStatus(410);
        $this->assertSame('anulada', $anulada->fresh()->estado);
        $this->assertNull($anulada->fresh()->firma_metodo);
    }

    public function test_permisos_de_la_bodega(): void
    {
        $salida = $this->salidaPorPantalla();

        // Sin sesión no se puede generar QR ni consultar estado
        $this->post(route('salidas.firma-qr', $salida))->assertRedirect(route('login'));
        $this->get(route('salidas.estado', $salida))->assertRedirect(route('login'));

        // Consulta no ve el QR ni puede generarlo
        $consulta = User::factory()->consulta()->create();
        $this->actingAs($consulta)->get(route('salidas.show', $salida))->assertOk()->assertDontSee('Firmar desde el celular');
        $this->actingAs($consulta)->post(route('salidas.firma-qr', $salida))->assertForbidden();
    }
}
