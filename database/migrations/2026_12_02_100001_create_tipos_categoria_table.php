<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tipos de categoría (mantenedor): agrupan las categorías (Insumos, Computadores, Telefonía…).
 * `cuenta_como_insumo` decide si sus productos suman en el consumo de insumos del informe mensual y los reportes;
 * los demás tipos se informan aparte. Las categorías existentes quedan en «Insumos», así los informes ya emitidos no cambian.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tipos_categoria', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();
            $table->boolean('cuenta_como_insumo')->default(false);
            $table->string('descripcion')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        $ahora = now();
        $insumos = DB::table('tipos_categoria')->insertGetId([
            'nombre' => 'Insumos', 'cuenta_como_insumo' => true,
            'descripcion' => 'Papel, tinta, tóner y otros consumibles de impresión',
            'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora,
        ]);
        DB::table('tipos_categoria')->insert([
            'nombre' => 'Equipos y otros', 'cuenta_como_insumo' => false,
            'descripcion' => 'Computadores, impresoras, celulares y otros artículos',
            'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora,
        ]);

        Schema::table('categorias', function (Blueprint $table) {
            $table->foreignId('tipo_categoria_id')->nullable()->after('nombre')->constrained('tipos_categoria');
        });
        DB::table('categorias')->update(['tipo_categoria_id' => $insumos]);
    }

    public function down(): void
    {
        Schema::table('categorias', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tipo_categoria_id');
        });
        Schema::dropIfExists('tipos_categoria');
    }
};
