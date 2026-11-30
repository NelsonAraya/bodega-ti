<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kardex: cada cambio de stock queda registrado aquí con el saldo resultante.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('movimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->string('tipo', 20); // entrada | salida | ajuste | anulacion
            $table->integer('cantidad'); // positiva suma, negativa resta
            $table->integer('stock_anterior');
            $table->integer('stock_posterior');
            $table->dateTime('fecha');
            $table->morphs('documento'); // Entrada / Salida / Ajuste
            $table->foreignId('departamento_id')->nullable()->constrained('departamentos')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('observacion')->nullable();
            $table->timestamps();

            $table->index(['producto_id', 'fecha']);
            $table->index(['departamento_id', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('movimientos');
    }
};
