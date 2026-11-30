<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entradas', function (Blueprint $table) {
            $table->id();
            // Folio del acta de recepción: AR-2026-0001 (correlativo por año)
            $table->unsignedSmallInteger('anio');
            $table->unsignedInteger('numero');
            $table->string('folio', 20)->unique();
            $table->dateTime('fecha');

            $table->foreignId('proveedor_id')->nullable()->constrained('proveedores')->restrictOnDelete();
            $table->string('tipo_documento', 40);
            $table->string('numero_documento', 50)->nullable();

            // Quien entrega (proveedor / transportista / funcionario)
            $table->string('entregado_por_nombre', 150);
            $table->string('entregado_por_rut', 12)->nullable();
            $table->string('entregado_por_cargo', 120)->nullable();

            // Quien recibe en bodega (usuario del sistema)
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();

            $table->text('observaciones')->nullable();

            // Estado del acta (gestión de firma y anulación: Paso 5)
            $table->string('estado', 20)->default('pendiente_firma'); // pendiente_firma | firmada | anulada
            $table->string('archivo_firmado')->nullable();
            $table->timestamp('anulada_at')->nullable();
            $table->foreignId('anulada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_anulacion')->nullable();

            $table->timestamps();

            $table->unique(['anio', 'numero']);
            $table->index('fecha');
        });

        Schema::create('entrada_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entrada_id')->constrained('entradas')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->unsignedInteger('cantidad');
            $table->decimal('precio_unitario', 12, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entrada_detalles');
        Schema::dropIfExists('entradas');
    }
};
