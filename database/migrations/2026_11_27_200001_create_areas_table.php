<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Áreas como mantenedor propio: los departamentos ya no escriben el área, la eligen de esta tabla.
 * Las áreas que ya tenían los departamentos se traspasan automáticamente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();
            $table->string('descripcion')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::table('departamentos', function (Blueprint $table) {
            $table->foreignId('area_id')->nullable()->after('sigla')->constrained('areas')->restrictOnDelete();
        });

        // Traspasar las áreas que ya usaban los departamentos (en una instalación nueva no hay ninguna:
        // la tabla queda vacía y los departamentos se crean desde el sistema)
        $usadas = DB::table('departamentos')->whereNotNull('area')->where('area', '!=', '')->distinct()->pluck('area')->all();
        $ids = [];
        foreach ($usadas as $nombre) {
            $nombre = trim(preg_replace('/\s+/u', ' ', $nombre));
            $clave = mb_strtolower($nombre);
            if ($nombre === '' || isset($ids[$clave])) {
                continue;
            }
            $ids[$clave] = DB::table('areas')->insertGetId(['nombre' => $nombre, 'activo' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (DB::table('departamentos')->whereNotNull('area')->get(['id', 'area']) as $d) {
            $clave = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $d->area)));
            if (isset($ids[$clave])) {
                DB::table('departamentos')->where('id', $d->id)->update(['area_id' => $ids[$clave]]);
            }
        }

        Schema::table('departamentos', function (Blueprint $table) {
            $table->dropColumn('area');
        });
    }

    public function down(): void
    {
        Schema::table('departamentos', function (Blueprint $table) {
            $table->string('area', 50)->nullable()->after('sigla');
        });
        foreach (DB::table('departamentos')->join('areas', 'areas.id', '=', 'departamentos.area_id')->get(['departamentos.id', 'areas.nombre']) as $d) {
            DB::table('departamentos')->where('id', $d->id)->update(['area' => $d->nombre]);
        }
        Schema::table('departamentos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('area_id');
        });
        Schema::dropIfExists('areas');
    }
};
