<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Departamento;
use App\Models\Producto;
use App\Models\Receptor;
use App\Models\TipoCategoria;
use App\Models\User;
use App\Services\InformeMensual;
use App\Services\InventarioService;
use App\Services\ReporteConsumo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Tipos de categoría (mantenedor): los tipos que no cuentan como insumo (computadores, celulares…)
 * no se mezclan con los insumos en reportes ni en el informe mensual.
 */
class TipoCategoriaTest extends TestCase
{
    use RefreshDatabase;

    private User $usuario;
    private Producto $carta;
    private Producto $notebook;
    private Producto $celular;
    private TipoCategoria $computadores;
    private Departamento $finanzas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-20 12:00'));
        $this->seed(\Database\Seeders\CatalogoInicialSeeder::class);
        $this->usuario = User::factory()->admin()->create();
        $this->actingAs($this->usuario);

        $this->carta = Producto::where('codigo', 'PAP-CARTA')->first();
        $this->computadores = TipoCategoria::create(['nombre' => 'Computadores', 'cuenta_como_insumo' => false]);
        $telefonia = TipoCategoria::create(['nombre' => 'Telefonía', 'cuenta_como_insumo' => false]);
        $this->notebook = $this->producto('EQ-NB', 'Notebook 14"', Categoria::create(['nombre' => 'Notebooks', 'tipo_categoria_id' => $this->computadores->id]));
        $this->celular = $this->producto('EQ-CEL', 'Celular básico', Categoria::create(['nombre' => 'Celulares', 'tipo_categoria_id' => $telefonia->id]));
        $this->finanzas = Departamento::where('nombre', 'Finanzas')->first();

        $s = app(InventarioService::class);
        $s->registrarEntrada(['fecha' => Carbon::parse('2026-11-02'), 'tipo_documento' => 'Factura', 'entregado_por_nombre' => 'Proveedor'], [
            ['producto_id' => $this->carta->id, 'cantidad' => 100, 'precio_unitario' => 3500],
            ['producto_id' => $this->notebook->id, 'cantidad' => 3, 'precio_unitario' => 600000],
            ['producto_id' => $this->celular->id, 'cantidad' => 10, 'precio_unitario' => 50000],
        ], $this->usuario);

        $receptor = Receptor::create(['nombre' => 'Ana Pérez', 'departamento_id' => $this->finanzas->id]);
        // Un acta con insumo, notebook y celulares, y otra solo con un notebook
        foreach ([[[$this->carta, 10], [$this->notebook, 1], [$this->celular, 4]], [[$this->notebook, 1]]] as $items) {
            $s->registrarSalida([
                'fecha' => Carbon::parse('2026-11-05 10:00'), 'departamento_id' => $this->finanzas->id,
                'receptor_id' => $receptor->id, 'recibido_por_nombre' => $receptor->nombre,
            ], collect($items)->map(fn ($i) => ['producto_id' => $i[0]->id, 'cantidad' => $i[1]])->all(), $this->usuario);
        }
    }

    private function producto(string $codigo, string $nombre, Categoria $categoria): Producto
    {
        return Producto::create([
            'codigo' => $codigo, 'nombre' => $nombre, 'categoria_id' => $categoria->id,
            'unidad_medida' => 'Unidad', 'stock_minimo' => 0,
        ]);
    }

    public function test_mantenedor_de_tipos(): void
    {
        $this->get(route('tipos-categoria.index'))->assertOk()->assertSee('Computadores')->assertSee('Se informa aparte');

        $this->post(route('tipos-categoria.store'), ['nombre' => '  Accesorios   y periféricos ', 'cuenta_como_insumo' => 1, 'activo' => 1])
            ->assertRedirect(route('tipos-categoria.index'));
        $accesorios = TipoCategoria::where('nombre', 'Accesorios y periféricos')->first();
        $this->assertTrue($accesorios->cuenta_como_insumo);

        $this->post(route('tipos-categoria.store'), ['nombre' => 'Computadores'])->assertSessionHasErrors('nombre');

        // Solo el administrador
        $this->actingAs(User::factory()->create())->get(route('tipos-categoria.index'))->assertForbidden();
    }

    public function test_no_se_cambia_si_cuenta_como_insumo_un_tipo_con_movimientos(): void
    {
        $this->put(route('tipos-categoria.update', $this->computadores), ['nombre' => 'Computadores', 'cuenta_como_insumo' => 1, 'activo' => 1])
            ->assertSessionHasErrors('cuenta_como_insumo');
        $this->assertFalse($this->computadores->fresh()->cuenta_como_insumo);

        // El nombre sí se puede cambiar
        $this->put(route('tipos-categoria.update', $this->computadores), ['nombre' => 'Computación', 'activo' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Computación', $this->computadores->fresh()->nombre);

        // Un tipo con categorías no se elimina
        $this->delete(route('tipos-categoria.destroy', $this->computadores))->assertSessionHas('error');
        $this->assertNotNull($this->computadores->fresh());
    }

    public function test_categoria_elige_tipo_y_no_lo_cambia_con_movimientos(): void
    {
        $this->post(route('categorias.store'), ['nombre' => 'Impresoras', 'tipo_categoria_id' => $this->computadores->id, 'activo' => 1])->assertRedirect();
        $impresoras = Categoria::where('nombre', 'Impresoras')->first();
        $this->assertFalse($impresoras->esInsumo());

        $this->post(route('categorias.store'), ['nombre' => 'Otra'])->assertSessionHasErrors('tipo_categoria_id');
        $this->post(route('categorias.store'), ['nombre' => 'Otra', 'tipo_categoria_id' => 999])->assertSessionHasErrors('tipo_categoria_id');

        // Un tipo inactivo no se ofrece para categorías nuevas
        $inactivo = TipoCategoria::create(['nombre' => 'Viejo', 'activo' => false]);
        $this->post(route('categorias.store'), ['nombre' => 'Otra', 'tipo_categoria_id' => $inactivo->id])->assertSessionHasErrors('tipo_categoria_id');

        // Sin movimientos se puede cambiar el tipo; con movimientos no
        $insumos = TipoCategoria::where('nombre', 'Insumos')->first();
        $this->put(route('categorias.update', $impresoras), ['nombre' => 'Impresoras', 'tipo_categoria_id' => $insumos->id, 'activo' => 1])
            ->assertSessionHasNoErrors();
        $notebooks = $this->notebook->categoria;
        $this->put(route('categorias.update', $notebooks), ['nombre' => 'Notebooks', 'tipo_categoria_id' => $insumos->id, 'activo' => 1])
            ->assertSessionHasErrors('tipo_categoria_id');
        $this->assertSame($this->computadores->id, $notebooks->fresh()->tipo_categoria_id);
    }

    public function test_producto_con_movimientos_no_pasa_a_categoria_de_otro_tipo(): void
    {
        $datos = ['codigo' => 'PAP-CARTA', 'nombre' => $this->carta->nombre, 'unidad_medida' => 'Resma', 'stock_minimo' => 20, 'activo' => 1];

        $this->put(route('productos.update', $this->carta), $datos + ['categoria_id' => $this->notebook->categoria_id])
            ->assertSessionHasErrors('categoria_id');
        $this->assertNotSame($this->notebook->categoria_id, $this->carta->fresh()->categoria_id);

        $tinta = Categoria::where('nombre', 'Tinta')->first();
        $this->put(route('productos.update', $this->carta), $datos + ['categoria_id' => $tinta->id])->assertSessionHasNoErrors();
        $this->assertSame($tinta->id, $this->carta->fresh()->categoria_id);
    }

    public function test_informe_mensual_separa_insumos_y_agrupa_lo_demas_por_tipo(): void
    {
        $informe = app(InformeMensual::class)->generar(Carbon::parse('2026-11-01'));

        // Consumo de insumos: solo el papel, en el acta mixta
        $this->assertSame(10, $informe->totales->unidades);
        $this->assertSame(1, $informe->totales->actas);
        $this->assertSame([$this->carta->id], $informe->productos->pluck('producto.id')->all());
        $this->assertSame([$this->carta->id], $informe->stock->pluck('producto.id')->filter(fn ($id) => $id === $this->carta->id)->values()->all());
        $this->assertNotContains($this->notebook->id, $informe->stock->pluck('producto.id'));

        // Lo demás, aparte y por tipo
        $eq = $informe->equipos;
        $this->assertTrue($eq->hay);
        $this->assertSame(6, $eq->totales->unidades); // 2 notebooks + 4 celulares
        $this->assertSame(2, $eq->totales->actas);
        $this->assertSame(['Telefonía' => 4, 'Computadores' => 2], $eq->porTipo->pluck('unidades', 'tipo')->all());
        $this->assertSame(1, $eq->stock->firstWhere('producto.id', $this->notebook->id)->cierre);

        $this->get(route('reportes.mensual', ['mes' => '2026-11']))->assertOk()->assertSee('Equipos y otros artículos')->assertSee('Telefonía');
        $this->get(route('reportes.mensual', ['mes' => '2026-11', 'formato' => 'pdf']))->assertOk();
    }

    public function test_excel_del_informe_trae_hojas_de_equipos(): void
    {
        $respuesta = $this->get(route('reportes.mensual', ['mes' => '2026-11', 'formato' => 'excel']));
        $respuesta->assertOk();

        $archivo = tempnam(sys_get_temp_dir(), 'xls');
        file_put_contents($archivo, $respuesta->streamedContent());
        $libro = IOFactory::load($archivo);
        unlink($archivo);

        $this->assertNotNull($libro->getSheetByName('Equipos'));
        $this->assertNotNull($libro->getSheetByName('Stock equipos'));
    }

    public function test_sin_equipos_en_el_mes_ni_stock_no_aparece_la_seccion(): void
    {
        $this->assertSame(0, app(InformeMensual::class)->generar(Carbon::parse('2026-10-01'))->equipos->totales->unidades);

        // Si nada es «equipo» (forzado solo para la prueba), la sección no aparece
        TipoCategoria::query()->update(['cuenta_como_insumo' => true]);
        $this->assertFalse(app(InformeMensual::class)->generar(Carbon::parse('2026-11-01'))->equipos->hay);
    }

    public function test_reportes_e_inicio_muestran_solo_insumos_por_defecto(): void
    {
        $reporte = app(ReporteConsumo::class);
        $filtros = ['desde' => '2026-11-01', 'hasta' => '2026-11-30'];

        $this->assertSame(16, $reporte->totales($filtros)->unidades);
        $this->assertSame(16, $reporte->totales($filtros + ['tipo' => 'todos'])->unidades);
        $this->assertSame(10, $reporte->totales($filtros + ['tipo' => 'insumo'])->unidades);
        $this->assertSame(6, $reporte->totales($filtros + ['tipo' => 'otros'])->unidades);
        $this->assertSame(2, $reporte->totales($filtros + ['tipo' => (string) $this->computadores->id])->unidades);

        $ids = fn ($r) => $r->assertOk()->viewData('productos')->pluck('id')->sort()->values()->all();
        $this->assertSame([$this->carta->id], $ids($this->get(route('reportes.consumo', ['periodo' => 'mes_actual']))));
        $this->assertSame([$this->notebook->id], $ids($this->get(route('reportes.consumo', ['periodo' => 'mes_actual', 'tipo' => $this->computadores->id]))));
        $this->assertSame(collect([$this->notebook->id, $this->celular->id])->sort()->values()->all(),
            $ids($this->get(route('reportes.consumo', ['periodo' => 'mes_actual', 'tipo' => 'otros']))));
        $this->get(route('reportes.consumo', ['periodo' => 'mes_actual', 'tipo' => 'xx']))->assertSessionHasErrors('tipo');
        $this->get(route('reportes.consumo', ['periodo' => 'mes_actual', 'tipo' => '9999']))->assertSessionHasErrors('tipo');

        // Elegir una categoría manda sobre el tipo por defecto
        $this->assertSame([$this->celular->id], $ids($this->get(route('reportes.consumo', ['periodo' => 'mes_actual', 'categoria_id' => $this->celular->categoria_id]))));

        $proyeccion = fn ($r) => $r->assertOk()->viewData('filas')->pluck('producto.id');
        $this->assertNotContains($this->notebook->id, $proyeccion($this->get(route('reportes.proyeccion'))));
        $this->assertContains($this->notebook->id, $proyeccion($this->get(route('reportes.proyeccion', ['tipo' => 'todos']))));

        $this->get(route('dashboard'))->assertOk()->assertViewHas('mes', fn ($m) => $m->unidades === 10);
    }

    public function test_alertas_se_filtran_por_tipo(): void
    {
        $this->notebook->update(['stock_minimo' => 5]); // stock 1 → en alerta
        $alertas = fn ($r) => $r->assertOk()->viewData('productos')->pluck('id');

        $this->assertContains($this->notebook->id, $alertas($this->get(route('alertas.stock'))));
        $this->assertNotContains($this->notebook->id, $alertas($this->get(route('alertas.stock', ['tipo' => 'insumo']))));
        $this->assertContains($this->notebook->id, $alertas($this->get(route('alertas.stock', ['tipo' => 'otros']))));
        $this->assertContains($this->notebook->id, $alertas($this->get(route('alertas.stock', ['tipo' => 'basura']))));
    }
}
