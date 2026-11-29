<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            ReferentielSeeder::class,
        ]);

        // Produits d'exemple : seulement en développement (php artisan db:seed --class=DemoSeeder pour forcer)
        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}
