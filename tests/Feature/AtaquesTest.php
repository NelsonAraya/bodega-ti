<?php

namespace Tests\Feature;

use App\Models\Departamento;
use App\Models\Entrada;
use App\Models\Producto;
use App\Models\Salida;
use App\Models\Solicitud;
use App\Models\User;
use App\Services\SolicitudService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Pruebas de ataque: inyección, acceso indebido, manipulación de formularios y archivos maliciosos.
 */
class AtaquesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Producto $carta;
    private Departamento $finanzas;
    private Departamento $rrhh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CatalogoInicialSeeder::class);
        $this->admin = User::factory()->admin()->create();
        $this->carta = Producto::where('codigo', 'PAP-CARTA')->first();
        $this->finanzas = Departamento::where('nombre', 'Finanzas')->first();
        $this->rrhh = Departamento::where('nombre', 'Recursos Humanos')->first();

        $this->actingAs($this->admin)->post(route('entradas.store'), [
            'tipo_documento' => 'Factura', 'entregado_por_nombre' => 'Proveedor',
            'items' => [['producto_id' => $this->carta->id, 'cantidad' => 50, 'precio_unitario' => '']],
        ])->assertSessionHasNoErrors();
        $this->post(route('salidas.store'), [
            'departamento_id' => $this->finanzas->id, 'nuevo_receptor' => '1', 'nuevo_nombre' => 'Persona Uno',
            'items' => [['producto_id' => $this->carta->id, 'cantidad' => 5]],
        ])->assertSessionHasNoErrors();
        auth()->logout();
    }

    private function solicitud(User $de, Departamento $centro): Solicitud
    {
        return app(SolicitudService::class)->registrar(
            ['departamento_id' => $centro->id, 'solicitante_nombre' => $de->name, 'medio' => 'sistema'],
            [['producto_id' => $this->carta->id, 'cantidad' => 3]], $de);
    }

    /** Todas las pantallas GET con parámetros maliciosos: nunca error 500 ni SQL ejecutado. */
    public function test_parametros_maliciosos_en_todas_las_pantallas(): void
    {
        $sol = $this->solicitud($this->admin, $this->finanzas);
        $ids = ['entrada' => Entrada::first()->id, 'salida' => Salida::first()->id, 'solicitud' => $sol->id,
            'usuario' => $this->admin->id, 'producto' => $this->carta->id, 'departamento' => $this->finanzas->id,
            'categoria' => 1, 'area' => 1, 'receptor' => 1, 'proveedor' => 1];

        $nombres = ['desde', 'hasta', 'mes', 'producto_id', 'departamento_id', 'area_id', 'categoria_id', 'tipo_categoria_id', 'tipo',
            'estado', 'q', 'buscar', 'periodo', 'metrica', 'solicitud', 'page', 'activo', 'orden', 'descargar', 'formato'];
        $cargas = [
            "' OR 1=1 -- ", '1; DROP TABLE productos; --', '<script>alert(1)</script>', '../../.env',
            '99999999999999999999999', '-1', '2026-13-45', '0000-00', ['x' => ['y']], '%', '\\', "\0",
        ];

        $rutas = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array('GET', $r->methods()) && in_array('auth', $r->gatherMiddleware()))
            ->reject(fn ($r) => str_contains($r->uri(), 'verify-email') || $r->uri() === 'confirm-password');

        $productos = Producto::count();
        $this->actingAs($this->admin);
        $fallos = [];
        foreach ($rutas as $ruta) {
            $uri = preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $ids[$m[1]] ?? 1, $ruta->uri());
            foreach ($cargas as $carga) {
                $params = array_fill_keys($nombres, $carga);
                foreach ([[], ['formato' => 'excel']] as $extra) {
                    $r = $this->get('/'.$uri.'?'.http_build_query($extra + $params));
                    if ($r->getStatusCode() >= 500) {
                        $fallos["/{$uri} ".json_encode($extra)][] = json_encode($carga);
                    }
                }
            }
        }

        $this->assertSame([], array_map(fn ($c) => implode(' | ', array_unique($c)), $fallos));
        $this->assertSame($productos, Producto::count(), 'la tabla de productos sigue intacta');
    }

    /** Un solicitante no puede ver ni tocar nada fuera de sus propias solicitudes. */
    public function test_solicitante_no_accede_a_lo_ajeno(): void
    {
        $yo = User::factory()->solicitante()->create();
        $yo->centrosAutorizados()->attach($this->finanzas);
        $otro = User::factory()->solicitante()->create();
        $ajena = $this->solicitud($otro, $this->finanzas);
        $entrada = Entrada::first();
        $salida = Salida::first();

        $this->actingAs($yo);
        foreach ([
            route('solicitudes.show', $ajena), route('solicitudes.acta', $ajena),
            route('entradas.index'), route('entradas.show', $entrada), route('entradas.acta', $entrada), route('entradas.firmada', $entrada),
            route('salidas.index'), route('salidas.show', $salida), route('salidas.acta', $salida), route('salidas.firmada', $salida),
            route('kardex.productos'), route('kardex.departamentos'), route('alertas.stock'), route('reportes.mensual'),
            route('usuarios.index'), route('productos.index'), route('salidas.create'), route('entradas.create'),
        ] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->post(route('solicitudes.cancelar', $ajena))->assertForbidden();
        $this->post(route('solicitudes.aprobar', $ajena), ['aprobadas' => [$ajena->detalles()->first()->id => 3]])->assertForbidden();
        $this->post(route('salidas.anular', $salida), ['motivo_anulacion' => 'Intento malicioso de anular'])->assertForbidden();
        $this->post(route('salidas.store'), [])->assertForbidden();
        $this->post(route('usuarios.store'), [])->assertForbidden();
        $this->assertSame('pendiente', $ajena->fresh()->estado);
        $this->assertNotSame('anulada', $salida->fresh()->estado);
    }

    /** Campos agregados a mano en el formulario no se guardan (rol, activo, estado, user_id, folio...). */
    public function test_manipulacion_de_formularios(): void
    {
        $yo = User::factory()->solicitante()->create();
        $yo->centrosAutorizados()->attach($this->finanzas);
        $otro = User::factory()->solicitante()->create();

        // Perfil: intentar volverse admin
        $this->actingAs($yo)->patch(route('profile.update'), [
            'name' => 'Yo', 'email' => $yo->email, 'rol' => 'admin', 'activo' => 1, 'id' => 999,
        ]);
        $this->assertSame('solicitante', $yo->fresh()->rol);

        // Solicitud para un centro no autorizado
        $this->post(route('solicitudes.store'), [
            'departamento_id' => $this->rrhh->id, 'items' => [['producto_id' => $this->carta->id, 'cantidad' => 1]],
        ])->assertSessionHasErrors('departamento_id');

        // Solicitud con campos inyectados: estado, user_id, folio, medio, nombre ajeno
        $this->post(route('solicitudes.store'), [
            'departamento_id' => $this->finanzas->id, 'estado' => 'aprobada', 'user_id' => $otro->id, 'folio' => 'SO-HACK',
            'solicitante_nombre' => 'Otra Persona', 'medio' => 'memo',
            'items' => [['producto_id' => $this->carta->id, 'cantidad' => 2, 'cantidad_aprobada' => 2]],
        ])->assertSessionHasNoErrors();
        $s = Solicitud::latest('id')->first();
        $this->assertSame(['pendiente', $yo->id, $yo->name, 'sistema'], [$s->estado, (int) $s->user_id, $s->solicitante_nombre, $s->medio]);
        $this->assertStringStartsWith('SO-', $s->folio);
        $this->assertNotSame('SO-HACK', $s->folio);
        $this->assertNull($s->detalles()->first()->cantidad_aprobada);

        // Cantidades negativas, decimales o texto
        foreach ([-5, 0, 1.5, 'abc', ['x']] as $mala) {
            $this->post(route('solicitudes.store'), [
                'departamento_id' => $this->finanzas->id, 'items' => [['producto_id' => $this->carta->id, 'cantidad' => $mala]],
            ])->assertSessionHasErrors();
        }
    }

    /** Bodega: cantidades manipuladas, despacho a otro centro, aprobar líneas de otra solicitud. */
    public function test_manipulacion_de_cantidades_y_despachos(): void
    {
        $this->actingAs($this->admin);
        $stock = $this->carta->fresh()->stock_actual;

        foreach ([-10, 0, 'abc', 999999] as $mala) {
            $this->post(route('salidas.store'), [
                'departamento_id' => $this->finanzas->id, 'nuevo_receptor' => '1', 'nuevo_nombre' => 'X',
                'items' => [['producto_id' => $this->carta->id, 'cantidad' => $mala]],
            ])->assertSessionHasErrors();
        }
        $this->post(route('entradas.store'), [
            'tipo_documento' => 'Factura', 'entregado_por_nombre' => 'P',
            'items' => [['producto_id' => $this->carta->id, 'cantidad' => -100, 'precio_unitario' => '']],
        ])->assertSessionHasErrors();
        $this->assertSame($stock, $this->carta->fresh()->stock_actual);

        // Aprobar usando la línea de OTRA solicitud no afecta a esa otra
        $a = $this->solicitud($this->admin, $this->finanzas);
        $b = $this->solicitud($this->admin, $this->rrhh);
        $this->post(route('solicitudes.aprobar', $a), ['aprobadas' => [$b->detalles()->first()->id => 3]]);
        $this->assertNull($b->detalles()->first()->cantidad_aprobada);

        // Despachar una solicitud de Finanzas hacia RRHH o por más de lo aprobado
        $this->post(route('solicitudes.aprobar', $b), ['aprobadas' => [$b->detalles()->first()->id => 3]]);
        foreach ([[$this->finanzas, 3], [$this->rrhh, 4]] as [$centro, $cant]) {
            $this->post(route('salidas.store'), [
                'solicitud_id' => $b->id, 'departamento_id' => $centro->id, 'nuevo_receptor' => '1', 'nuevo_nombre' => 'X',
                'items' => [['producto_id' => $this->carta->id, 'cantidad' => $cant]],
            ]);
        }
        $this->assertSame(0, (int) $b->detalles()->first()->cantidad_entregada);
        $this->assertSame($stock, $this->carta->fresh()->stock_actual);

        // Anular dos veces no revierte dos veces
        $salida = Salida::first();
        $this->post(route('salidas.anular', $salida), ['motivo_anulacion' => 'Primera anulación válida']);
        $despues = $this->carta->fresh()->stock_actual;
        $this->post(route('salidas.anular', $salida), ['motivo_anulacion' => 'Segunda anulación indebida']);
        $this->assertSame($despues, $this->carta->fresh()->stock_actual);
    }

    /** Archivos maliciosos al subir el acta firmada. */
    public function test_subida_de_archivos_maliciosos(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin);
        $salida = Salida::first();

        // Archivos REALES en disco: el tipo se detecta por su contenido, como en el servidor
        $real = function (string $nombre, string $contenido) {
            $ruta = tempnam(sys_get_temp_dir(), 'atk');
            file_put_contents($ruta, $contenido);

            return new UploadedFile($ruta, $nombre, null, null, true);
        };
        $maliciosos = [
            $real('shell.php', '<?php system($_GET["c"]); ?>'),
            $real('acta.pdf', '<?php system($_GET["c"]); ?>'),                 // PHP disfrazado de PDF
            $real('acta.php.pdf', '<?php echo 1; ?>'),
            $real('acta.html', '<html><script>alert(1)</script></html>'),
            $real('acta.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            $real('acta.pdf', '<html><body><script>alert(1)</script></body></html>'),  // HTML disfrazado de PDF
            $real('foto.jpg', '<html><body><script>alert(1)</script></body></html>'),  // HTML disfrazado de imagen
            $real('acta.php', "%PDF-1.4
%%EOF"),                               // PDF válido con nombre .php
            $real('grande.pdf', "%PDF-1.4\n".str_repeat('A', 11 * 1024 * 1024)),     // más de 10 MB
        ];
        $aceptados = [];
        foreach ($maliciosos as $i => $f) {
            $this->post(route('salidas.firmada.store', $salida), ['archivo' => $f]);
            if ($salida->fresh()->archivo_firmado !== null) {
                $aceptados[] = $i.':'.$f->getClientOriginalName();
                $salida->forceFill(['archivo_firmado' => null, 'estado' => 'pendiente_firma'])->save();
            }
        }
        $this->assertSame([], $aceptados, 'archivos maliciosos aceptados');
        $this->assertNull($salida->fresh()->archivo_firmado);
        $this->assertSame([], Storage::disk('local')->allFiles());

        // Un PDF real sí se acepta, y se guarda con nombre del sistema (no el del usuario)
        $pdf = $real('../../../public/x.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $this->post(route('salidas.firmada.store', $salida), ['archivo' => $pdf])->assertSessionHasNoErrors();
        $ruta = $salida->fresh()->archivo_firmado;
        $this->assertStringStartsWith('actas-firmadas/salidas/', $ruta);
        $this->assertStringEndsWith('.pdf', $ruta);
        $this->assertStringNotContainsString('..', $ruta);
    }

    /** Texto con código en nombres: se muestra como texto en pantallas, PDF y no se ejecuta. */
    public function test_codigo_en_textos_se_muestra_escapado(): void
    {
        $xss = '<script>alert("x")</script><img src=x onerror=alert(1)>';
        $this->actingAs($this->admin)->post(route('salidas.store'), [
            'departamento_id' => $this->finanzas->id, 'nuevo_receptor' => '1', 'nuevo_nombre' => $xss,
            'observacion' => $xss, 'items' => [['producto_id' => $this->carta->id, 'cantidad' => 1]],
        ]);
        $salida = Salida::latest('id')->first();

        foreach ([route('salidas.show', $salida), route('salidas.index'), route('kardex.productos', ['producto_id' => $this->carta->id]),
            route('receptores.index'), route('kardex.departamentos', ['q' => $xss])] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsStringIgnoringCase('<script>alert', $html, $url);
            $this->assertStringNotContainsStringIgnoringCase('<img src=x', $html, $url);
        }
    }

    /** Los filtros manipulados se descartan, pero los válidos siguen funcionando. */
    public function test_filtros_validos_siguen_funcionando(): void
    {
        $this->actingAs($this->admin);
        $folio = Salida::first()->folio;
        $hoy = now()->format('Y-m-d');

        $this->get(route('salidas.index', ['desde' => $hoy, 'hasta' => $hoy]))->assertOk()->assertSee($folio);
        $this->get(route('salidas.index', ['desde' => '2000-01-01', 'hasta' => '2000-01-31']))->assertOk()->assertDontSee($folio);
        // Fecha imposible o lista: se ignora el filtro (muestra todo) en vez de fallar
        $this->get(route('salidas.index', ['desde' => '2026-13-45']))->assertOk()->assertSee($folio);
        $this->get('/salidas?desde[x]=y')->assertOk()->assertSee($folio);
        $this->get('/salidas?formato=excel&desde=abc')->assertOk();
        $this->get(route('reportes.mensual', ['mes' => now()->format('Y-m')]))->assertOk();
        $this->get(route('reportes.mensual', ['mes' => '2026-99']))->assertSessionHasErrors('mes');
        $this->get('/reportes/mensual?mes[x]=y')->assertOk();
    }

    /** Un acta o solicitud con demasiadas líneas se rechaza (evita saturar el servidor). */
    public function test_tope_de_lineas_por_documento(): void
    {
        $this->actingAs($this->admin);
        $lineas = array_fill(0, 101, ['producto_id' => $this->carta->id, 'cantidad' => 1, 'precio_unitario' => '']);
        $antes = [Entrada::count(), Salida::count(), Solicitud::count()];

        $this->post(route('entradas.store'), ['tipo_documento' => 'Factura', 'entregado_por_nombre' => 'P', 'items' => $lineas])
            ->assertSessionHasErrors(['items' => 'Máximo 100 productos por documento.']);
        $this->post(route('salidas.store'), ['departamento_id' => $this->finanzas->id, 'nuevo_receptor' => '1', 'nuevo_nombre' => 'X', 'items' => $lineas])
            ->assertSessionHasErrors('items');
        $this->post(route('solicitudes.store'), ['departamento_id' => $this->finanzas->id, 'solicitante_nombre' => 'X', 'medio' => 'correo', 'items' => $lineas])
            ->assertSessionHasErrors('items');

        $this->assertSame($antes, [Entrada::count(), Salida::count(), Solicitud::count()]);
    }

    /** Sin sesión no se llega a nada (ni a los escaneos ni a los PDF). */
    public function test_sin_sesion_todo_redirige_al_login(): void
    {
        $rutas = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array('auth', $r->gatherMiddleware()) && ! str_contains($r->uri(), 'verify-email'));

        foreach ($rutas as $ruta) {
            $uri = '/'.preg_replace('/\{\w+\??\}/', '1', $ruta->uri());
            $metodo = in_array('GET', $ruta->methods()) ? 'get' : strtolower($ruta->methods()[0]);
            $this->{$metodo}($uri)->assertRedirect(route('login'));
        }
    }
}
