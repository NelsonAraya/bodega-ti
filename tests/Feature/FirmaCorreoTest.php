<?php

namespace Tests\Feature;

use App\Mail\ActaEntregaFirmada;
use App\Models\Departamento;
use App\Models\Producto;
use App\Models\Receptor;
use App\Models\Salida;
use App\Models\User;
use App\Services\InventarioService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Envío por correo del acta de entrega firmada (2026-12-01):
 * desde el celular justo después de firmar, y desde la pantalla del acta (bodega).
 */
class FirmaCorreoTest extends TestCase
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
        Mail::fake();
        $this->seed(\Database\Seeders\CatalogoInicialSeeder::class);
        $this->usuario = User::factory()->create(['rut' => '11.111.111-1', 'cargo' => 'Encargado de Bodega']);

        $this->carta = Producto::where('codigo', 'PAP-CARTA')->first();
        app(InventarioService::class)->registrarEntrada([
            'fecha' => now(), 'tipo_documento' => 'Factura', 'entregado_por_nombre' => 'Pedro Soto',
        ], [['producto_id' => $this->carta->id, 'cantidad' => 50, 'precio_unitario' => null]], $this->usuario);

        $this->depto = Departamento::where('nombre', 'Finanzas')->first();
        $this->receptor = Receptor::create([
            'nombre' => 'María González', 'rut' => self::RUT, 'email' => 'maria@institucion.cl', 'departamento_id' => $this->depto->id,
        ]);
    }

    private function salida(): Salida
    {
        $this->actingAs($this->usuario)->post(route('salidas.store'), [
            'departamento_id' => $this->depto->id,
            'receptor_id' => $this->receptor->id,
            'items' => [['producto_id' => $this->carta->id, 'cantidad' => 5]],
        ])->assertSessionHasNoErrors();
        auth()->logout();

        return Salida::latest('id')->first();
    }

    private function firmaPng(): string
    {
        $img = imagecreatetruecolor(400, 160);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imageline($img, 20, 120, 380, 40, imagecolorallocate($img, 0, 0, 0));
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }

    /** Firma desde el "celular" y devuelve el enlace usado. */
    private function firmar(Salida $salida, string $metodo = 'pantalla'): string
    {
        $url = $salida->urlFirma();
        $datos = ['rut' => self::RUT, 'metodo' => $metodo, 'conforme' => '1'];
        if ($metodo === 'pantalla') {
            $datos['firma'] = $this->firmaPng();
        } else {
            $ruta = tempnam(sys_get_temp_dir(), 'foto');
            imagejpeg(imagecreatetruecolor(600, 800), $ruta);
            $datos['foto'] = new UploadedFile($ruta, 'foto.jpg', null, null, true);
        }
        $this->post($url, $datos)->assertRedirect($url);

        return $url;
    }

    public function test_al_firmar_puede_enviarse_el_acta_a_su_correo(): void
    {
        $salida = $this->salida();
        $url = $this->firmar($salida);

        $this->get($url)->assertOk()->assertSee('¡Acta firmada!')->assertSee('Enviar acta a mi correo');

        $this->from($url)->post(route('firma.salida.correo', $salida), ['email' => 'maria.personal@correo.cl'])
            ->assertRedirect($url)->assertSessionHas('correo_ok', 'maria.personal@correo.cl');
        $this->get($url)->assertSee('Enviamos el acta firmada a');

        Mail::assertSent(ActaEntregaFirmada::class, function (ActaEntregaFirmada $mail) use ($salida) {
            $adjuntos = $mail->attachments();

            return $mail->hasTo('maria.personal@correo.cl')
                && $mail->salida->is($salida)
                && count($adjuntos) === 1
                && $adjuntos[0]->as === "Acta-Entrega-{$salida->folio}.pdf";
        });

        $envio = $salida->correos()->first();
        $this->assertSame('celular', $envio->origen);
        $this->assertNull($envio->user_id);

        // El PDF adjunto se genera de verdad, con la firma
        $mail = new ActaEntregaFirmada($salida->fresh());
        $this->assertStringContainsString($salida->folio, $mail->render());
        $this->assertStringStartsWith('%PDF', $salida->fresh()->pdfActa()->output());
    }

    public function test_firmada_con_foto_adjunta_tambien_la_foto(): void
    {
        $salida = $this->salida();
        $url = $this->firmar($salida, 'foto');

        $this->from($url)->post(route('firma.salida.correo', $salida), ['email' => 'maria@institucion.cl'])->assertSessionHasNoErrors();

        Mail::assertSent(ActaEntregaFirmada::class, fn (ActaEntregaFirmada $mail) => count($mail->attachments()) === 2
            && $mail->attachments()[1]->as === "{$salida->folio}-firmada.jpg");
    }

    public function test_correo_invalido_y_maximo_de_envios_desde_el_celular(): void
    {
        $salida = $this->salida();
        $url = $this->firmar($salida);

        $this->from($url)->post(route('firma.salida.correo', $salida), ['email' => 'no-es-correo'])->assertSessionHasErrors('email');
        $this->from($url)->post(route('firma.salida.correo', $salida), [])->assertSessionHasErrors('email');

        foreach (['a@correo.cl', 'b@correo.cl', 'c@correo.cl'] as $email) {
            $this->from($url)->post(route('firma.salida.correo', $salida), ['email' => $email])->assertSessionHas('correo_ok');
        }
        $this->from($url)->post(route('firma.salida.correo', $salida), ['email' => 'd@correo.cl'])->assertSessionHas('correo_error');
        $this->get($url)->assertDontSee('Enviar acta a mi correo');

        Mail::assertSentCount(3);
    }

    public function test_sin_haber_firmado_en_ese_celular_no_se_puede_enviar(): void
    {
        $salida = $this->salida();

        // Acta aún sin firmar
        $this->post(route('firma.salida.correo', $salida), ['email' => 'x@correo.cl'])->assertStatus(410);

        // Firmada en otro celular (otra sesión)
        $this->firmar($salida);
        $this->flushSession();
        $this->post(route('firma.salida.correo', $salida), ['email' => 'x@correo.cl'])->assertStatus(410);

        // Pasado el plazo de 30 minutos, en el mismo celular
        $otra = $this->salida();
        $this->firmar($otra);
        $this->travel(31)->minutes();
        $this->post(route('firma.salida.correo', $otra), ['email' => 'x@correo.cl'])->assertStatus(410);

        Mail::assertNothingSent();
    }

    public function test_la_bodega_envia_el_acta_firmada_desde_la_pantalla(): void
    {
        $salida = $this->salida();

        // Pendiente de firma: no hay botón ni se puede enviar
        $this->actingAs($this->usuario)->get(route('salidas.show', $salida))->assertDontSee('Enviar por correo');
        $this->post(route('salidas.correo', $salida), ['email' => 'x@correo.cl'])->assertSessionHas('error');
        Mail::assertNothingSent();

        auth()->logout();
        $this->firmar($salida);

        // Firmada: botón con el correo de la ficha propuesto
        $this->actingAs($this->usuario)->get(route('salidas.show', $salida))
            ->assertSee('Enviar por correo')->assertSee('maria@institucion.cl');

        $this->post(route('salidas.correo', $salida), ['email' => 'jefatura@institucion.cl'])
            ->assertSessionHas('success', "Acta {$salida->folio} enviada a jefatura@institucion.cl.");
        $this->post(route('salidas.correo', $salida), ['email' => 'malo'])->assertSessionHasErrorsIn('correo', 'email');

        Mail::assertSent(ActaEntregaFirmada::class, fn ($mail) => $mail->hasTo('jefatura@institucion.cl'));
        $envio = $salida->correos()->first();
        $this->assertSame('bodega', $envio->origen);
        $this->assertSame($this->usuario->id, $envio->user_id);

        // Queda el historial en la pantalla
        $this->get(route('salidas.show', $salida))->assertSee('Enviada por correo')->assertSee('Enviado por '.$this->usuario->name);
    }

    public function test_permisos_del_envio_desde_la_bodega(): void
    {
        $salida = $this->salida();
        $this->firmar($salida);

        foreach ([User::factory()->consulta()->create(), User::factory()->solicitante()->create()] as $usuario) {
            $this->actingAs($usuario)->post(route('salidas.correo', $salida), ['email' => 'x@correo.cl'])->assertForbidden();
        }
        $this->actingAs(User::factory()->consulta()->create())->get(route('salidas.show', $salida))->assertDontSee('Enviar por correo');

        auth()->logout();
        $this->post(route('salidas.correo', $salida), ['email' => 'x@correo.cl'])->assertRedirect(route('login'));
        Mail::assertNothingSent();
    }
}
