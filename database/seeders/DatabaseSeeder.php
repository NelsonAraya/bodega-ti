<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * La instalación parte LIMPIA: sin categorías, productos, departamentos ni centros de costo
     * (se crean desde el sistema). El único dato inicial es el administrador:
     *     php artisan bodega:crear-admin
     *
     * El catálogo de ejemplo (CatalogoInicialSeeder) solo se usa en las pruebas automáticas, o a mano:
     *     php artisan db:seed --class=CatalogoInicialSeeder
     */
    public function run(): void
    {
        //
    }
}
