<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Datos mínimos del sistema: los temas base (diseños originales para varones
 * y mujeres). La base queda sin escuelas ni usuarios; el primer paso es crear
 * el superadmin con "php artisan portadas:crear-superadmin".
 *
 * Datos de demo para probar: php artisan db:seed --class=DemoSeeder
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(TemasBaseSeeder::class);
    }
}
