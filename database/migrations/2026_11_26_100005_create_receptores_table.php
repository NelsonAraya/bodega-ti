<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receptores', function (Blueprint $table) {
            $table->id();
            $table->string('rut', 12)->nullable()->unique();
            $table->string('nombre', 150);
            $table->string('cargo', 120)->nullable();
            $table->foreignId('departamento_id')->constrained('departamentos')->restrictOnDelete();
            $table->string('email', 150)->nullable();
            $table->string('telefono', 30)->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receptores');
    }
};
