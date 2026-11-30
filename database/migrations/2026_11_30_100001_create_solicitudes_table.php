<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Solicitudes de insumos (acta de pedido SO-AAAA-NNNN).
 * - Las crea un usuario con rol "solicitante" para uno de sus centros de costo autorizados,
 *   o la bodega a nombre de alguien que pidió por teléfono, correo, etc.
 * - La aprueba (total o parcialmente) o rechaza un administrador o bodeguero.
 * - Una solicitud no mueve stock: el stock cambia solo con el acta de entrega (salida).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Centros de costo para los que cada usuario solicitante puede pedir
        Schema::create('departamento_user', function (Blueprint $table) {
            $table->foreignId('departamento_id')->constrained('departamentos')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['departamento_id', 'user_id']);
        });

        Schema::create('solicitudes', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('anio');
            $table->unsignedInteger('numero');
            $table->string('folio', 20)->unique();
            $table->dateTime('fecha');

            $table->foreignId('departamento_id')->constrained('departamentos')->restrictOnDelete();

            // Quién registró la solicitud en el sistema (el propio solicitante o la bodega)
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            // Copia de los datos de quien pide (no cambia si después se edita el usuario)
            $table->string('solicitante_nombre', 150);
            $table->string('solicitante_rut', 12)->nullable();
            $table->string('solicitante_cargo', 120)->nullable();
            // sistema (la hizo el solicitante) | telefono | correo | presencial | memo (la registró la bodega)
            $table->string('medio', 20)->default('sistema');
            $table->text('comentario')->nullable();

            // pendiente | aprobada | rechazada | cancelada
            $table->string('estado', 20)->default('pendiente');
            $table->foreignId('revisada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revisada_at')->nullable();
            $table->text('observacion_revision')->nullable(); // motivo del rechazo o nota de la aprobación
            $table->timestamp('cancelada_at')->nullable();

            $table->timestamps();

            $table->unique(['anio', 'numero']);
            $table->index(['estado', 'fecha']);
            $table->index(['departamento_id', 'fecha']);
        });

        Schema::create('solicitud_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('solicitudes')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->unsignedInteger('cantidad_solicitada');
            $table->unsignedInteger('cantidad_aprobada')->nullable(); // se completa al aprobar
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitud_detalles');
        Schema::dropIfExists('solicitudes');
        Schema::dropIfExists('departamento_user');
    }
};
