<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Envíos por correo del acta de entrega firmada (2026-12-01): a qué correo, cuándo, desde dónde
 * (el celular de quien firmó o la bodega) y quién lo envió.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salida_correos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salida_id')->constrained('salidas');
            $table->string('email', 150);
            $table->string('origen', 10); // celular | bodega
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->string('ip', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salida_correos');
    }
};
