<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 30)->nullable()->unique();
            $table->string('nombre', 150);
            $table->foreignId('categoria_id')->constrained('categorias')->restrictOnDelete();
            $table->string('unidad_medida', 30)->default('Unidad');
            // Datos técnicos (tintas / tóner)
            $table->string('marca', 80)->nullable();
            $table->string('modelo', 80)->nullable();
            $table->string('color', 30)->nullable();
            $table->string('impresora_compatible')->nullable();
            // Stock: solo se modifica mediante entradas, salidas y ajustes
            $table->integer('stock_actual')->default(0);
            $table->integer('stock_minimo')->default(0);
            $table->decimal('precio_referencia', 12, 2)->nullable();
            $table->text('descripcion')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('productos');
    }
};
