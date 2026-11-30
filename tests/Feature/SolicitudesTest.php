<?php

namespace Tests\Feature;

use App\Models\Departamento;
use App\Models\Producto;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Solicitudes de insumos (parte 1): rol solicitante con centros autorizados, acta de pedido,
 * aprobación total o parcial, rechazo y cancelación.
 */
class SolicitudesTest extends TestCase
{
    use RefreshDatabase;

    private Departamento $finanzas;
    private Departamento $rrhh;
    private Departamento $informatica;
    private Producto $carta;
    private Producto $oficio;
    private User $solicitante;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CatalogoInicialSeeder::class);

        $this->finanzas = Departamento::where('nombre', 'Finanzas')->first();
        $this->rrhh = Departamento::where('nombre', 'Recursos Humanos')->first();
        $this->informatica = Departamento::where('nombre', 'Informática')->first();
        $this->carta = Producto::where('codigo', 'PAP-CARTA')->first();
        $this->oficio = Producto::where('codigo', 'PAP-OFICIO')->first();

        $this->solicitante = User::factory()->solicitante()->create([
            'name' => 'María González', 'rut' => '11.111.111-1', 'cargo' => 'Secretaria',
        ]);
        $this->solicitante->centrosAutorizados()->sync([$this->finanzas->id, $this->rrhh->id]);
    }

    private function pedir(Departamento $centro, array $items, ?User $como = null, array $extra = [])
    {
        return $this->actingAs($como ?? $this->solicitante)->post(route('solicitudes.store'), $extra + [
            'departamento_id' => $centro->id,
            'comentario' => 'Para la impresora de la oficina',
            'items' => collect($items)->map(fn ($i) => ['producto_id' => $i[0]->id, 'cantidad' => $i[1]])->all(),
        ]);
    }

    public function test_solicitante_pide_para_un_centro_autorizado(): void
    {
        $this->pedir($this->rrhh, [[$this->carta, 10], [$this->oficio, 2]])->assertSessionHasNoErrors()->assertRedirect();

        $solicitud = Solicitud::with('detalles')->first();
        $this->assertSame('SO-'.now()->year.'-0001', $solicitud->folio);
        $this->assertSame('pendiente', $solicitud->estado);
        $this->assertSame($this->rrhh->id, $solicitud->departamento_id);
        $this->assertSame(['María González', '11111111-1', 'Secretaria', 'sistema'],
            [$solicitud->solicitante_nombre, $solicitud->solicitante_rut, $solicitud->solicitante_cargo, $solicitud->medio]);
        $this->assertSame(12, $solicitud->total_solicitado);

        // No mueve stock
        $this->assertSame(0, $this->carta->fresh()->stock_actual);
        $this->assertDatabaseCount('movimientos', 0);

        // El siguiente folio es correlativo
        $this->pedir($this->finanzas, [[$this->carta, 1]]);
        $this->assertSame('SO-'.now()->year.'-0002', Solicitud::latest('id')->first()->folio);
    }

    public function test_solicitante_no_puede_pedir_para_un_centro_no_autorizado(): void
    {
        $this->pedir($this->informatica, [[$this->carta, 5]])->assertSessionHasErrors('departamento_id');
        $this->assertDatabaseCount('solicitudes', 0);

        // El formulario solo ofrece sus centros
        $this->actingAs($this->solicitante)->get(route('solicitudes.create'))->assertOk()
            ->assertSee('Finanzas')->assertSee('Recursos Humanos')->assertDontSee('Adquisiciones');
    }

    public function test_solicitante_solo_ve_sus_solicitudes_y_no_las_pantallas_de_bodega(): void
    {
        $this->pedir($this->finanzas, [[$this->carta, 3]]);
        $mia = Solicitud::first();

        $otro = User::factory()->solicitante()->create(['name' => 'Pedro Pérez']);
        $otro->centrosAutorizados()->sync([$this->finanzas->id]);
        $this->pedir($this->finanzas, [[$this->oficio, 1]], $otro);
        $ajena = Solicitud::where('solicitante_nombre', 'Pedro Pérez')->first();

        $this->actingAs($this->solicitante);
        $this->get(route('solicitudes.index'))->assertOk()->assertSee(route('solicitudes.show', $mia))->assertDontSee(route('solicitudes.show', $ajena))
            ->assertSee('Mis solicitudes')->assertDontSee(route('entradas.index'));
        $this->get(route('solicitudes.show', $mia))->assertOk();
        $this->get(route('solicitudes.acta', $mia))->assertOk();
        $this->get(route('solicitudes.show', $ajena))->assertForbidden();
        $this->get(route('solicitudes.acta', $ajena))->assertForbidden();

        // Inicio lo lleva a sus solicitudes; el resto de la bodega está prohibido
        $this->get(route('dashboard'))->assertRedirect(route('solicitudes.index'));
        foreach ([route('entradas.index'), route('salidas.index'), route('kardex.productos'), route('alertas.stock'),
            route('salidas.create'), route('productos.index'), route('reportes.consumo')] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('solicitudes.aprobar', $mia), ['aprobadas' => []])->assertForbidden();
    }

    public function test_bodega_aprueba_parcialmente(): void
    {
        $this->pedir($this->finanzas, [[$this->carta, 10], [$this->oficio, 4]]);
        $solicitud = Solicitud::with('detalles')->first();
        [$dCarta, $dOficio] = [$solicitud->detalles[0], $solicitud->detalles[1]];

        $bodeguero = User::factory()->create(['name' => 'Bruno Bodega']);
        $this->actingAs($bodeguero)->get(route('solicitudes.show', $solicitud))->assertOk()
            ->assertSee('Aprobar solicitud')->assertSee('Rechazar solicitud');

        // No puede aprobar más de lo pedido
        $this->post(route('solicitudes.aprobar', $solicitud), ['aprobadas' => [$dCarta->id => 11, $dOficio->id => 4]])
            ->assertSessionHas('error');
        $this->assertSame('pendiente', $solicitud->fresh()->estado);

        $this->post(route('solicitudes.aprobar', $solicitud), [
            'aprobadas' => [$dCarta->id => 6, $dOficio->id => 0],
            'observacion' => 'Se aprueba parte del papel por stock',
        ])->assertSessionHas('success', fn ($m) => str_contains($m, 'parcialmente'));

        $solicitud->refresh()->load('detalles');
        $this->assertSame('aprobada', $solicitud->estado);
        $this->assertSame($bodeguero->id, $solicitud->revisada_por);
        $this->assertSame([6, 0], $solicitud->detalles->pluck('cantidad_aprobada')->all());
        $this->assertSame(6, $solicitud->total_aprobado);

        // Ya no se puede volver a revisar ni cancelar
        $this->post(route('solicitudes.rechazar', $solicitud), ['motivo_rechazo' => 'Cambio de opinión'])->assertSessionHas('error');
        $this->actingAs($this->solicitante)->post(route('solicitudes.cancelar', $solicitud))->assertForbidden();

        // El solicitante ve el resultado
        $this->get(route('solicitudes.show', $solicitud))->assertSee('Solicitud aprobada')->assertSee('Se aprueba parte del papel por stock');
        $this->get(route('solicitudes.acta', $solicitud))->assertOk();
    }

    public function test_aprobar_todo_en_cero_obliga_a_rechazar(): void
    {
        $this->pedir($this->finanzas, [[$this->carta, 2]]);
        $solicitud = Solicitud::with('detalles')->first();

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('solicitudes.aprobar', $solicitud), ['aprobadas' => [$solicitud->detalles[0]->id => 0]])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'rechace'));
        $this->assertSame('pendiente', $solicitud->fresh()->estado);
    }

    public function test_rechazo_con_motivo_visible_para_el_solicitante(): void
    {
        $this->pedir($this->finanzas, [[$this->carta, 50]]);
        $solicitud = Solicitud::first();
        $this->actingAs(User::factory()->create());

        $this->post(route('solicitudes.rechazar', $solicitud), ['motivo_rechazo' => ''])->assertSessionHasErrors('motivo_rechazo');
        $this->post(route('solicitudes.rechazar', $solicitud), ['motivo_rechazo' => 'Ya se entregó papel este mes'])->assertSessionHas('success');
        $this->assertSame('rechazada', $solicitud->fresh()->estado);

        $this->actingAs($this->solicitante)->get(route('solicitudes.show', $solicitud))
            ->assertSee('Solicitud rechazada')->assertSee('Ya se entregó papel este mes');
    }

    public function test_solicitante_cancela_mientras_esta_pendiente(): void
    {
        $this->pedir($this->finanzas, [[$this->carta, 1]]);
        $solicitud = Solicitud::first();

        $this->actingAs($this->solicitante)->get(route('solicitudes.show', $solicitud))->assertSee('Cancelar solicitud');
        $this->post(route('solicitudes.cancelar', $solicitud))->assertSessionHas('success');
        $this->assertSame('cancelada', $solicitud->fresh()->estado);
        $this->assertNotNull($solicitud->fresh()->cancelada_at);

        // Otro usuario no puede cancelar una solicitud ajena
        $this->pedir($this->finanzas, [[$this->carta, 1]]);
        $this->actingAs(User::factory()->create())->post(route('solicitudes.cancelar', Solicitud::latest('id')->first()))->assertForbidden();
    }

    public function test_bodega_registra_a_nombre_de_alguien_para_cualquier_centro(): void
    {
        $bodeguero = User::factory()->create();

        // Debe indicar quién pidió y cómo
        $this->pedir($this->informatica, [[$this->carta, 3]], $bodeguero)->assertSessionHasErrors(['solicitante_nombre', 'medio']);

        $this->pedir($this->informatica, [[$this->carta, 3]], $bodeguero, [
            'solicitante_nombre' => 'Jorge Soto', 'solicitante_cargo' => 'Jefe TI', 'medio' => 'telefono',
        ])->assertSessionHasNoErrors();

        $solicitud = Solicitud::first();
        $this->assertSame(['Jorge Soto', 'telefono', $bodeguero->id], [$solicitud->solicitante_nombre, $solicitud->medio, $solicitud->user_id]);
        $this->assertTrue($solicitud->registradaPorBodega());
        $this->get(route('solicitudes.show', $solicitud))->assertSee('Teléfono')->assertSee('registrada por');
    }

    public function test_consulta_ve_solicitudes_pero_no_las_revisa(): void
    {
        $this->pedir($this->finanzas, [[$this->carta, 1]]);
        $solicitud = Solicitud::first();

        $this->actingAs(User::factory()->consulta()->create());
        $this->get(route('solicitudes.index'))->assertOk()->assertSee($solicitud->folio)->assertDontSee('+ Nueva solicitud');
        $this->get(route('solicitudes.show', $solicitud))->assertOk()->assertDontSee('Aprobar solicitud');
        $this->get(route('solicitudes.create'))->assertForbidden();
        $this->post(route('solicitudes.aprobar', $solicitud), ['aprobadas' => []])->assertForbidden();
    }

    public function test_contador_de_pendientes_en_el_menu_de_bodega(): void
    {
        $this->pedir($this->finanzas, [[$this->carta, 1]]);
        $this->pedir($this->rrhh, [[$this->carta, 1]]);

        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertSee('title="Solicitudes pendientes de revisar">2</span>', false);
    }

    // ---------------------------------------------------------------- Parte 2: despacho con acta de entrega

    /** Solicitud de Finanzas aprobada: carta 10 de 10, oficio 4 de 5. */
    private function solicitudAprobada(): Solicitud
    {
        $this->pedir($this->finanzas, [[$this->carta, 10], [$this->oficio, 5]]);
        $solicitud = Solicitud::latest('id')->with('detalles')->first();
        $this->actingAs(User::factory()->create())->post(route('solicitudes.aprobar', $solicitud), ['aprobadas' => [
            $solicitud->detalles[0]->id => 10, $solicitud->detalles[1]->id => 4,
        ]]);

        return $solicitud->fresh('detalles');
    }

    private function ingresar(Producto $producto, int $cantidad): void
    {
        app(\App\Services\InventarioService::class)->registrarEntrada(
            ['fecha' => now(), 'tipo_documento' => 'Factura', 'entregado_por_nombre' => 'Proveedor'],
            [['producto_id' => $producto->id, 'cantidad' => $cantidad, 'precio_unitario' => null]],
            User::factory()->admin()->create(),
        );
    }

    private function despachar(Solicitud $solicitud, array $items, array $extra = [])
    {
        return $this->post(route('salidas.store'), $extra + [
            'solicitud_id' => $solicitud->id,
            'departamento_id' => $solicitud->departamento_id,
            'nuevo_receptor' => '1',
            'nuevo_nombre' => $solicitud->solicitante_nombre,
            'items' => collect($items)->map(fn ($i) => ['producto_id' => $i[0]->id, 'cantidad' => $i[1]])->all(),
        ]);
    }

    public function test_despacho_parcial_y_luego_completo_con_actas_asociadas(): void
    {
        $solicitud = $this->solicitudAprobada();
        $this->assertSame('aprobada', $solicitud->estado);
        $this->ingresar($this->carta, 6);

        // El formulario viene lleno: centro fijo, solo productos con saldo y stock, y propone a quien pidió
        $this->get(route('salidas.create', ['solicitud' => $solicitud->id]))->assertOk()
            ->assertSee('Despachar solicitud')->assertSee($solicitud->folio)->assertSee('fijado por la solicitud')
            ->assertSee('María González')->assertSee('Sin stock por ahora');

        // Primera entrega: 6 de carta (no hay oficio)
        $this->despachar($solicitud, [[$this->carta, 6]])->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'entregada parcial') && str_contains($m, 'quedan 8'));
        $primera = \App\Models\Salida::latest('id')->first();
        $this->assertSame($solicitud->id, $primera->solicitud_id);
        $this->assertSame($solicitud->folio, $primera->numero_solicitud);

        $solicitud->refresh()->load('detalles');
        $this->assertSame('parcial', $solicitud->estado);
        $this->assertSame([6, 0], $solicitud->detalles->pluck('cantidad_entregada')->all());
        $this->assertSame(8, $solicitud->total_saldo);

        // Llega el resto y se completa con otra acta
        $this->ingresar($this->carta, 10);
        $this->ingresar($this->oficio, 10);
        $this->despachar($solicitud, [[$this->carta, 4], [$this->oficio, 4]])->assertSessionHasNoErrors();
        $this->assertSame('entregada', $solicitud->fresh()->estado);
        $this->assertSame(2, $solicitud->salidas()->count());

        // La solicitud muestra sus actas; el acta muestra su solicitud; los PDF cargan
        $this->get(route('solicitudes.show', $solicitud))->assertSee('Entregada completa')->assertSee($primera->folio)
            ->assertDontSee('Despachar (acta de entrega)');
        $this->get(route('salidas.show', $primera))->assertSee('Según solicitud')->assertSee($solicitud->folio);
        $this->get(route('salidas.acta', $primera))->assertOk();
        $this->get(route('solicitudes.acta', $solicitud))->assertOk();

        // El solicitante ve lo entregado y los folios de las actas (sin enlace a la pantalla de bodega)
        $this->actingAs($this->solicitante)->get(route('solicitudes.show', $solicitud))
            ->assertSee($primera->folio)->assertDontSee(route('salidas.show', $primera));
    }

    public function test_despacho_no_supera_el_saldo_ni_agrega_otros_productos(): void
    {
        $solicitud = $this->solicitudAprobada();
        $this->ingresar($this->carta, 50);
        $this->ingresar($this->oficio, 50);
        $opalina = Producto::where('codigo', 'PAP-OPALINA')->first();
        $this->ingresar($opalina, 5);

        $this->despachar($solicitud, [[$this->oficio, 5]])->assertSessionHas('error', fn ($m) => str_contains($m, 'quedan 4'));
        $this->despachar($solicitud, [[$opalina, 1]])->assertSessionHas('error', fn ($m) => str_contains($m, 'no está en la solicitud'));
        $this->despachar($solicitud, [[$this->carta, 1]], ['departamento_id' => $this->rrhh->id])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'otro centro de costo'));

        // Nada se guardó ni se movió el stock
        $this->assertSame(0, \App\Models\Salida::count());
        $this->assertSame(50, $this->carta->fresh()->stock_actual);
        $this->assertSame('aprobada', $solicitud->fresh()->estado);

        // Una pendiente (sin aprobar) no se puede despachar
        $this->pedir($this->finanzas, [[$this->carta, 1]]);
        $pendiente = Solicitud::latest('id')->first();
        $this->actingAs(User::factory()->create())->get(route('salidas.create', ['solicitud' => $pendiente->id]))
            ->assertRedirect(route('solicitudes.show', $pendiente));
    }

    public function test_anular_el_acta_devuelve_el_saldo_a_la_solicitud(): void
    {
        $solicitud = $this->solicitudAprobada();
        $this->ingresar($this->carta, 10);
        $this->ingresar($this->oficio, 4);
        $this->despachar($solicitud, [[$this->carta, 10], [$this->oficio, 4]]);
        $this->assertSame('entregada', $solicitud->fresh()->estado);

        $acta = \App\Models\Salida::first();
        $this->post(route('salidas.anular', $acta), ['motivo_anulacion' => 'Se entregó al centro equivocado'])->assertSessionHas('success');

        $solicitud->refresh()->load('detalles');
        $this->assertSame('aprobada', $solicitud->estado);
        $this->assertSame(14, $solicitud->total_saldo);
        $this->get(route('solicitudes.show', $solicitud))->assertSee('volvieron al saldo')->assertSee('Despachar (acta de entrega)');
    }

    public function test_cerrar_saldo(): void
    {
        $solicitud = $this->solicitudAprobada();
        $this->ingresar($this->carta, 10);
        $this->despachar($solicitud, [[$this->carta, 10]]);
        $this->assertSame('parcial', $solicitud->fresh()->estado);

        $this->post(route('solicitudes.cerrar-saldo', $solicitud), ['motivo_cierre' => ''])->assertSessionHasErrors('motivo_cierre');
        $this->post(route('solicitudes.cerrar-saldo', $solicitud), ['motivo_cierre' => 'Papel oficio descontinuado'])->assertSessionHas('success');

        $solicitud->refresh();
        $this->assertSame('cerrada', $solicitud->estado);
        $this->assertNotNull($solicitud->saldo_cerrado_at);
        $this->get(route('salidas.create', ['solicitud' => $solicitud->id]))->assertRedirect(route('solicitudes.show', $solicitud));

        $this->actingAs($this->solicitante)->get(route('solicitudes.show', $solicitud))
            ->assertSee('Cerrada con saldo')->assertSee('Papel oficio descontinuado');

        // Un solicitante no puede cerrar saldos
        $this->post(route('solicitudes.cerrar-saldo', $solicitud), ['motivo_cierre' => 'Intento'])->assertForbidden();
    }

    public function test_aviso_al_registrar_una_entrada_y_en_la_salida_directa(): void
    {
        $solicitud = $this->solicitudAprobada();
        $this->actingAs(User::factory()->create());

        $this->post(route('entradas.store'), [
            'tipo_documento' => 'Factura', 'entregado_por_nombre' => 'Pedro Soto',
            'items' => [['producto_id' => $this->oficio->id, 'cantidad' => 20, 'precio_unitario' => '']],
        ])->assertSessionHas('warning', fn ($m) => str_contains($m, '1 solicitud(es) aprobada(s)'));

        $entrada = \App\Models\Entrada::latest('id')->first();
        $this->get(route('entradas.show', $entrada))->assertSee('Solicitudes aprobadas esperando estos productos')
            ->assertSee($solicitud->folio)->assertSee(route('salidas.create', ['solicitud' => $solicitud->id]), false);

        // Una salida directa avisa que el centro de costo tiene solicitudes por entregar
        $this->get(route('salidas.create'))->assertOk()->assertSee($solicitud->folio)->assertSee('tiene solicitudes aprobadas por entregar');

        // Filtro "por entregar"
        $this->get(route('solicitudes.index', ['estado' => 'por_entregar']))->assertSee(route('solicitudes.show', $solicitud));
    }

    // ---------------------------------------------------------------- Parte 3: kardex e informe mensual

    public function test_kardex_muestra_la_solicitud_y_filtra_por_ella(): void
    {
        $solicitud = $this->solicitudAprobada();
        $this->ingresar($this->carta, 20);
        $this->despachar($solicitud, [[$this->carta, 10]]);

        // Una salida directa del mismo producto (sin solicitud)
        $this->post(route('salidas.store'), [
            'departamento_id' => $this->rrhh->id, 'nuevo_receptor' => '1', 'nuevo_nombre' => 'Rosa Díaz',
            'items' => [['producto_id' => $this->carta->id, 'cantidad' => 3]],
        ])->assertSessionHasNoErrors();
        $directa = \App\Models\Salida::whereNull('solicitud_id')->first();

        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('kardex.productos', ['producto_id' => $this->carta->id]))->assertOk()
            ->assertSee($solicitud->folio)->assertSee($directa->folio);
        $this->get(route('kardex.productos', ['producto_id' => $this->carta->id, 'solicitud' => $solicitud->folio]))->assertOk()
            ->assertSee($solicitud->folio)->assertDontSee($directa->folio);
        $this->get(route('kardex.departamentos', ['departamento_id' => $this->finanzas->id]))->assertOk()->assertSee($solicitud->folio);
        $this->get(route('kardex.departamentos', ['solicitud' => $solicitud->folio]))->assertOk();

        $this->get(route('kardex.productos', ['producto_id' => $this->carta->id, 'formato' => 'excel']))->assertOk();
        $this->get(route('kardex.departamentos', ['departamento_id' => $this->finanzas->id, 'formato' => 'excel']))->assertOk();
    }

    public function test_informe_mensual_con_solicitudes_no_cambia_despues_del_cierre(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-10 10:00'));
        $solicitud = $this->solicitudAprobada();            // carta 10, oficio 4 aprobados
        $this->ingresar($this->carta, 6);

        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-12 10:00'));
        $this->despachar($solicitud, [[$this->carta, 6]]);  // parcial en noviembre
        $this->pedir($this->rrhh, [[$this->oficio, 2]]);    // otra que queda sin revisar
        $this->actingAs(User::factory()->create());

        $informe = fn () => app(\App\Services\InformeMensual::class)->generar(\Illuminate\Support\Carbon::parse('2026-11-01'));
        $verificar = function (object $i) use ($solicitud) {
            $so = $i->solicitudes;
            $this->assertSame(2, $so->recibidas);
            $this->assertSame(1, $so->porEstado['parcial']);
            $this->assertSame(1, $so->porEstado['pendiente']);
            $fila = $so->delMes->firstWhere(fn ($f) => $f->solicitud->id === $solicitud->id);
            $this->assertSame(['parcial', 14, 6], [$fila->estado, $fila->aprobado, $fila->entregado]);
            $this->assertSame(2.0, $fila->dias_respuesta);
            $this->assertSame(1, $so->pendientes_revision);
            $this->assertSame(1, $so->por_entregar);
            // Por entregar al cierre: 4 de carta y 4 de oficio
            $this->assertEqualsCanonicalizing(['PAP-CARTA' => 4, 'PAP-OFICIO' => 4],
                $so->pendientePorProducto->mapWithKeys(fn ($p) => [$p->producto->codigo => $p->saldo])->all());
            $this->assertSame([1, 0], [$i->totales->actas_con_solicitud, $i->totales->actas_directas]);
            // El folio del acta lleva su solicitud entre paréntesis
            $this->assertStringContainsString("({$solicitud->folio})", $i->productos->first()->folios[0]);
        };
        $verificar($informe());

        // En diciembre se completa y luego se anula esa primera acta: el informe de noviembre no cambia
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-03 10:00'));
        $this->ingresar($this->carta, 10);
        $this->ingresar($this->oficio, 10);
        $this->despachar($solicitud, [[$this->carta, 4], [$this->oficio, 4]]);
        $this->assertSame('entregada', $solicitud->fresh()->estado);
        $this->actingAs(User::factory()->admin()->create())
            ->post(route('salidas.anular', \App\Models\Salida::orderBy('id')->first()), ['motivo_anulacion' => 'Corrección posterior al cierre']);
        $verificar($informe());

        // Pantalla, PDF y Excel del informe
        $this->get(route('reportes.mensual', ['mes' => '2026-11']))->assertOk()
            ->assertSee('Solicitudes de insumos')->assertSee($solicitud->folio)->assertSee('Entregada parcial');
        $this->get(route('reportes.mensual', ['mes' => '2026-11', 'formato' => 'pdf']))->assertOk();
        $this->get(route('reportes.mensual', ['mes' => '2026-11', 'formato' => 'excel']))->assertOk();
    }

    public function test_admin_asigna_centros_al_crear_y_editar_un_solicitante(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $datos = [
            'name' => 'Ana Pide', 'email' => 'ana@institucion.cl', 'rol' => 'solicitante', 'activo' => '1',
            'password' => 'clave-segura-1', 'password_confirmation' => 'clave-segura-1',
        ];

        // Un solicitante necesita al menos un centro
        $this->post(route('usuarios.store'), $datos)->assertSessionHasErrors('centros');

        $this->post(route('usuarios.store'), $datos + ['centros' => [$this->finanzas->id, $this->informatica->id]])
            ->assertSessionHas('success');
        $ana = User::where('email', 'ana@institucion.cl')->first();
        $this->assertEqualsCanonicalizing([$this->finanzas->id, $this->informatica->id], $ana->centrosAutorizados->pluck('id')->all());

        // Al cambiarlo a otro rol se quitan los centros
        $this->put(route('usuarios.update', $ana), ['name' => 'Ana Pide', 'email' => 'ana@institucion.cl', 'rol' => 'consulta', 'activo' => '1'])
            ->assertSessionHas('success');
        $this->assertCount(0, $ana->fresh()->centrosAutorizados);
    }
}
