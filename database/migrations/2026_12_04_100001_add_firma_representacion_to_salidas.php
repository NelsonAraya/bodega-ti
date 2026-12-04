<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Firma por QR en representación (2026-12-04): otra persona (p. ej. la secretaria) firma en nombre de quien recibe,
 * dejando su nombre y RUT. firma_rut ya existe (guarda el RUT de quien firmó); se agrega su nombre y la marca.
 * No se guarda como receptor. Las actas ya firmadas quedan igual (firma_representacion = false).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salidas', function (Blueprint $table) {
            $table->boolean('firma_representacion')->default(false)->after('firma_rut');
            $table->string('firma_nombre', 150)->nullable()->after('firma_representacion');
        });
    }

    public function down(): void
    {
        Schema::table('salidas', function (Blueprint $table) {
            $table->dropColumn(['firma_representacion', 'firma_nombre']);
        });
    }
};
