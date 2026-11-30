<?php

namespace Tests\Feature;

use App\Models\Departamento;
use App\Models\Entrada;
use App\Models\Movimiento;
use App\Models\Producto;
use App\Models\Salida;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Integridad del kardex con todos los caminos que mueven stock mezclados: entradas, salidas directas,
 * despachos de solicitudes (parciales), anulaciones de entradas y de salidas, y cierre de saldo.
 * Al final verifica que el kardex, el stock, las actas y lo entregado de cada solicitud cuadren.
 */
class IntegridadKardexTest extends TestCase
{
    use RefreshDatabase;

    public function test_kardex_stock_actas_y_solicitudes_cuadran(): void
    {
        $this->seed(\Database\Seeders\CatalogoInicialSeeder::class);
        $carta = Producto::where('codigo', 'PAP-CARTA')->first();
        $oficio = Producto::where('codigo', 'PAP-OFICIO')->first();
        $finanzas = Departamento::where('nombre', 'Finanzas')->first();
        $rrhh = Departamento::where('nombre', 'Recursos Humanos')->first();
        $bodega = User::factory()->admin()->create();
        $this->actingAs($bodega);

        $entrar = fn (Producto $p, int $c) => $this->post(route('entradas.store'), [
            'tipo_documento' => 'Factura', 'entregado_por_nombre' => 'Proveedor',
            'items' => [['producto_id' => $p->id, 'cantidad' => $c, 'precio_unitario' => '']],
        ])->assertSessionHasNoErrors();
        $salir = fn (Departamento $d, array $items, array $extra = []) => $this->post(route('salidas.store'), $extra + [
            'departamento_id' => $d->id, 'nuevo_receptor' => '1', 'nuevo_nombre' => 'Persona '.uniqid(),
            'items' => collect($items)->map(fn ($i) => ['producto_id' => $i[0]->id, 'cantidad' => $i[1]])->all(),
        ])->assertSessionHasNoErrors();
        $anular = fn ($ruta, $acta) => $this->post(route($ruta, $acta), ['motivo_anulacion' => 'Corrección de prueba de integridad'])
            ->assertSessionHas('success');

        // Stock inicial y salidas directas
        $entrar($carta, 40);
        $entrar($oficio, 10);
        $entrar($carta, 5);
        $salir($finanzas, [[$carta, 8], [$oficio, 2]]);
        $salir($rrhh, [[$carta, 3]]);

        // Solicitud aprobada parcialmente y despachada en dos veces
        $sol = app(\App\Services\SolicitudService::class)->registrar(
            ['departamento_id' => $finanzas->id, 'solicitante_nombre' => 'Ana', 'medio' => 'correo'],
            [['producto_id' => $carta->id, 'cantidad' => 30], ['producto_id' => $oficio->id, 'cantidad' => 12]], $bodega);
        $sol->load('detalles');
        $this->post(route('solicitudes.aprobar', $sol), ['aprobadas' => [$sol->detalles[0]->id => 25, $sol->detalles[1]->id => 12]]);
        $salir($finanzas, [[$carta, 20], [$oficio, 8]], ['solicitud_id' => $sol->id]);
        $entrar($oficio, 6);
        $salir($finanzas, [[$oficio, 4]], ['solicitud_id' => $sol->id]);

        // Se anula una entrega directa y una del despacho (vuelve al saldo); se anula una entrada que aún alcanza
        $anular('salidas.anular', Salida::where('departamento_id', $rrhh->id)->first());
        $anular('salidas.anular', Salida::where('solicitud_id', $sol->id)->orderBy('id')->first());
        $anular('entradas.anular', Entrada::orderByDesc('id')->first()); // las 6 de oficio
        $this->assertSame('parcial', $sol->fresh()->estado); // queda vigente el segundo despacho (4 de oficio)

        // Se vuelve a despachar parte y se cierra el saldo
        $salir($finanzas, [[$carta, 10]], ['solicitud_id' => $sol->id]);
        $this->post(route('solicitudes.cerrar-saldo', $sol), ['motivo_cierre' => 'No se entregará el resto'])->assertSessionHas('success');

        // Salida directa que no alcanza: no debe guardar nada
        $antes = Movimiento::count();
        $this->post(route('salidas.store'), [
            'departamento_id' => $rrhh->id, 'nuevo_receptor' => '1', 'nuevo_nombre' => 'Sin stock',
            'items' => [['producto_id' => $oficio->id, 'cantidad' => 999]],
        ])->assertSessionHasErrors();
        $this->assertSame($antes, Movimiento::count());

        $this->verificarIntegridad();

        // Valores esperados a mano: carta 40+5−8−3−20+3(anula RRHH)+20(anula despacho)−10 = 27
        // oficio 10−2−8+6−4+8(anula despacho)−6(anula entrada) = 4
        $this->assertSame([27, 4], [$carta->fresh()->stock_actual, $oficio->fresh()->stock_actual]);
        $sol->refresh()->load('detalles');
        $this->assertSame(['cerrada', 10, 4], [$sol->estado, $sol->detalles[0]->cantidad_entregada, $sol->detalles[1]->cantidad_entregada]);

        // El kardex por producto muestra el saldo final correcto
        $this->get(route('kardex.productos', ['producto_id' => $carta->id]))->assertOk()->assertSee('27');
    }

    private function verificarIntegridad(): void
    {
        foreach (Producto::all() as $p) {
            $saldo = 0;
            foreach (Movimiento::where('producto_id', $p->id)->orderBy('id')->get() as $m) {
                $this->assertSame($saldo, (int) $m->stock_anterior, "{$p->codigo}: movimiento {$m->id} no parte del saldo anterior");
                $this->assertSame((int) $m->stock_anterior + (int) $m->cantidad, (int) $m->stock_posterior, "{$p->codigo}: movimiento {$m->id} mal sumado");
                $this->assertGreaterThanOrEqual(0, (int) $m->stock_posterior);
                $saldo = (int) $m->stock_posterior;
            }
            $this->assertSame($saldo, (int) $p->stock_actual, "{$p->codigo}: stock distinto del kardex");
            $this->assertSame((int) Movimiento::where('producto_id', $p->id)->sum('cantidad'), (int) $p->stock_actual);
        }

        foreach (['entrada' => [Entrada::class, 1], 'salida' => [Salida::class, -1]] as $tipo => [$modelo, $signo]) {
            foreach ($modelo::with('detalles')->get() as $acta) {
                $movs = Movimiento::where('documento_type', $tipo)->where('documento_id', $acta->id);
                $this->assertSame($signo * (int) $acta->detalles->sum('cantidad'), (int) (clone $movs)->where('tipo', $tipo)->sum('cantidad'), "{$acta->folio}: kardex ≠ acta");
                $this->assertSame($acta->estaAnulada() ? -$signo * (int) $acta->detalles->sum('cantidad') : 0,
                    (int) (clone $movs)->where('tipo', 'anulacion')->sum('cantidad'), "{$acta->folio}: anulación mal registrada");
            }
        }

        foreach (Solicitud::with('detalles')->get() as $s) {
            foreach ($s->detalles as $d) {
                $real = (int) DB::table('salida_detalles')->join('salidas', 'salidas.id', '=', 'salida_detalles.salida_id')
                    ->where('salidas.solicitud_id', $s->id)->where('salidas.estado', '!=', 'anulada')
                    ->where('salida_detalles.producto_id', $d->producto_id)->sum('salida_detalles.cantidad');
                $this->assertSame($real, (int) $d->cantidad_entregada, "{$s->folio}: entregado no coincide con sus actas");
                $this->assertLessThanOrEqual((int) $d->cantidad_aprobada, $real, "{$s->folio}: se entregó más de lo aprobado");
            }
        }
    }
}
