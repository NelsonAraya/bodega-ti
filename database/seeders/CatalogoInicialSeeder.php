<?php

namespace Database\Seeders;

use App\Models\Categoria;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Producto;
use App\Models\TipoCategoria;
use Illuminate\Database\Seeder;

/**
 * Datos iniciales de EJEMPLO. Se pueden editar o desactivar desde el sistema.
 */
class CatalogoInicialSeeder extends Seeder
{
    public function run(): void
    {
        $categorias = [
            'Papel' => 'Hojas carta, oficio, opalina y otros papeles',
            'Tinta' => 'Botellas y cartuchos de tinta',
            'Tóner' => 'Tóner para impresoras láser',
        ];

        // El tipo «Insumos» lo crea la migración de tipos de categoría
        $insumos = TipoCategoria::firstOrCreate(['nombre' => 'Insumos'], ['cuenta_como_insumo' => true]);
        foreach ($categorias as $nombre => $descripcion) {
            Categoria::firstOrCreate(['nombre' => $nombre], ['descripcion' => $descripcion, 'tipo_categoria_id' => $insumos->id]);
        }

        $papel = Categoria::where('nombre', 'Papel')->first();

        $productos = [
            ['codigo' => 'PAP-CARTA', 'nombre' => 'Resma papel carta 75 g (500 hojas)', 'unidad_medida' => 'Resma', 'stock_minimo' => 20],
            ['codigo' => 'PAP-OFICIO', 'nombre' => 'Resma papel oficio 75 g (500 hojas)', 'unidad_medida' => 'Resma', 'stock_minimo' => 20],
            ['codigo' => 'PAP-OPALINA', 'nombre' => 'Opalina carta 180 g', 'unidad_medida' => 'Paquete', 'stock_minimo' => 5],
        ];

        foreach ($productos as $producto) {
            Producto::firstOrCreate(['codigo' => $producto['codigo']], $producto + ['categoria_id' => $papel->id]);
        }

        $areas = [];
        foreach (['Administración Central', 'Educación', 'Salud', 'Otro'] as $nombre) {
            $areas[$nombre] = Area::firstOrCreate(['nombre' => $nombre])->id;
        }

        $departamentos = [
            ['nombre' => 'Informática', 'sigla' => 'TI', 'area' => 'Administración Central'],
            ['nombre' => 'Finanzas', 'area' => 'Administración Central'],
            ['nombre' => 'Recursos Humanos', 'sigla' => 'RRHH', 'area' => 'Administración Central'],
            ['nombre' => 'Adquisiciones', 'area' => 'Administración Central'],
            ['nombre' => 'Secretaría General', 'area' => 'Administración Central'],
            ['nombre' => 'Área de Educación', 'area' => 'Educación'],
            ['nombre' => 'Área de Salud', 'area' => 'Salud'],
        ];

        foreach ($departamentos as $departamento) {
            $departamento['area_id'] = $areas[$departamento['area']];
            unset($departamento['area']);
            Departamento::firstOrCreate(['nombre' => $departamento['nombre']], $departamento);
        }
    }
}
