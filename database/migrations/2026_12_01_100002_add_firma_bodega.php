<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Firma de quien emite el acta (usuario de bodega), 2026-12-01.
 * Cada usuario guarda su firma en el Perfil; al emitir un acta se guarda una COPIA en el acta,
 * para que el acta no cambie si después el usuario cambia o borra su firma.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('firma')->nullable()->after('cargo');
        });
        foreach (['entradas', 'salidas'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->string('firma_bodega')->nullable()->after('archivo_firmado');
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('firma'));
        foreach (['entradas', 'salidas'] as $tabla) {
            Schema::table($tabla, fn (Blueprint $table) => $table->dropColumn('firma_bodega'));
        }
    }
};
