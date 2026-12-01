<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Firma del acta de entrega desde el celular con un código QR (2026-12-01).
 * Quien recibe escanea el QR, confirma su RUT y firma con el dedo o saca una foto del acta firmada en papel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salidas', function (Blueprint $table) {
            // Vencimiento del QR vigente (null = sin QR). Generar uno nuevo invalida el anterior.
            $table->dateTime('firma_qr_expira_at')->nullable()->after('archivo_firmado');
            // Cómo firmó desde el celular: pantalla (con el dedo) | foto (del acta en papel)
            $table->string('firma_metodo', 10)->nullable()->after('firma_qr_expira_at');
            // Imagen PNG de la firma hecha con el dedo (disco privado)
            $table->string('firma_imagen')->nullable()->after('firma_metodo');
            // Registro de la firma: cuándo, con qué RUT y desde dónde
            $table->dateTime('firmada_at')->nullable()->after('firma_imagen');
            $table->string('firma_rut', 12)->nullable()->after('firmada_at');
            $table->string('firma_ip', 45)->nullable()->after('firma_rut');
            $table->string('firma_navegador')->nullable()->after('firma_ip');
        });
    }

    public function down(): void
    {
        Schema::table('salidas', function (Blueprint $table) {
            $table->dropColumn(['firma_qr_expira_at', 'firma_metodo', 'firma_imagen', 'firmada_at', 'firma_rut', 'firma_ip', 'firma_navegador']);
        });
    }
};
