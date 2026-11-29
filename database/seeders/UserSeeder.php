<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // ⚠️ Changer ces mots de passe dès la première connexion.
        User::firstOrCreate(['email' => 'admin@camy.km'], [
            'name' => 'Administrateur',
            'password' => 'admin1234',
            'role' => Role::Admin,
        ]);

        User::firstOrCreate(['email' => 'caisse@camy.km'], [
            'name' => 'Caisse 1',
            'password' => 'caisse1234',
            'role' => Role::Caissier,
        ]);

    }
}
