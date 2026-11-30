<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paso 10: roles y permisos.
 * rol: admin (todo + usuarios) | bodeguero (registra y anula) | consulta (solo ve).
 * Los usuarios existentes al momento de migrar quedan como administradores.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('rol', 20)->default('consulta')->after('cargo');
            $table->boolean('activo')->default(true)->after('rol');
        });

        DB::table('users')->update(['rol' => 'admin']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['rol', 'activo']);
        });
    }
};
