<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Solicitudes, parte 2: despacho con acta de entrega asociada.
 * - salidas.solicitud_id: el acta de entrega que despacha (total o parcialmente) una solicitud aprobada.
 * - solicitud_detalles.cantidad_entregada: suma de las actas de entrega VIGENTES de la solicitud
 *   (se recalcula al despachar y al anular; SolicitudService::recalcular).
 * - Cierre de saldo: cuando lo que falta ya no se va a entregar.
 * Nuevos estados de la solicitud: parcial (entregada parcial), entregada y cerrada (saldo cerrado).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salidas', function (Blueprint $table) {
            $table->foreignId('solicitud_id')->nullable()->after('departamento_id')->constrained('solicitudes')->restrictOnDelete();
        });

        Schema::table('solicitud_detalles', function (Blueprint $table) {
            $table->unsignedInteger('cantidad_entregada')->default(0)->after('cantidad_aprobada');
        });

        Schema::table('solicitudes', function (Blueprint $table) {
            $table->timestamp('saldo_cerrado_at')->nullable()->after('cancelada_at');
            $table->foreignId('saldo_cerrado_por')->nullable()->after('saldo_cerrado_at')->constrained('users')->nullOnDelete();
            $table->string('motivo_cierre_saldo')->nullable()->after('saldo_cerrado_por');
        });
    }

    public function down(): void
    {
        Schema::table('solicitudes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('saldo_cerrado_por');
            $table->dropColumn(['saldo_cerrado_at', 'motivo_cierre_saldo']);
        });
        Schema::table('solicitud_detalles', fn (Blueprint $table) => $table->dropColumn('cantidad_entregada'));
        Schema::table('salidas', fn (Blueprint $table) => $table->dropConstrainedForeignId('solicitud_id'));
    }
};
