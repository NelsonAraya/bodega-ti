<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salidas', function (Blueprint $table) {
            $table->id();
            // Folio del acta de entrega: AE-2026-0001 (correlativo por año)
            $table->unsignedSmallInteger('anio');
            $table->unsignedInteger('numero');
            $table->string('folio', 20)->unique();
            $table->dateTime('fecha');

            // Destino
            $table->foreignId('departamento_id')->constrained('departamentos')->restrictOnDelete();
            $table->foreignId('receptor_id')->constrained('receptores')->restrictOnDelete();

            // Copia de los datos de quien recibe al momento de emitir el acta
            // (si después se edita el receptor, el acta conserva lo que se firmó)
            $table->string('recibido_por_nombre', 150);
            $table->string('recibido_por_rut', 12)->nullable();
            $table->string('recibido_por_cargo', 120)->nullable();

            // Quien entrega (usuario de bodega)
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();

            $table->string('numero_solicitud', 50)->nullable(); // memo, correo, ticket
            $table->string('motivo')->nullable();
            $table->text('observaciones')->nullable();

            // Estado del acta (gestión de firma y anulación: Paso 5)
            $table->string('estado', 20)->default('pendiente_firma'); // pendiente_firma | firmada | anulada
            $table->string('archivo_firmado')->nullable();
            $table->timestamp('anulada_at')->nullable();
            $table->foreignId('anulada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('motivo_anulacion')->nullable();

            $table->timestamps();

            $table->unique(['anio', 'numero']);
            $table->index(['departamento_id', 'fecha']);
            $table->index('fecha');
        });

        Schema::create('salida_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salida_id')->constrained('salidas')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->unsignedInteger('cantidad');
            // Precio de referencia del producto al momento de la salida (para costo por departamento)
            $table->decimal('precio_unitario', 12, 2)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salida_detalles');
        Schema::dropIfExists('salidas');
    }
};
