<?php

namespace Database\Seeders;

use App\Models\Categorie;
use App\Models\Client;
use App\Models\Depot;
use Illuminate\Database\Seeder;

class ReferentielSeeder extends Seeder
{
    public function run(): void
    {
        Depot::firstOrCreate(['code' => 'MAG'], ['nom' => 'Librairie (rayons)', 'principal' => true]);
        Depot::firstOrCreate(['code' => 'RES'], ['nom' => 'Réserve']);

        $arbre = [
            'Manuels scolaires' => ['Maternelle', 'Primaire', 'Collège', 'Lycée', 'Enseignement coranique / arabe'],
            'Livres' => ['Dictionnaires', 'Romans et littérature', 'Jeunesse', 'Religion', 'Parascolaire (annales, cahiers de vacances)', 'Universitaire'],
            'Cahiers et papeterie' => ['Cahiers', 'Protège-cahiers et couvre-livres', 'Papier et feuilles', 'Carnets et répertoires'],
            'Écriture' => ['Stylos', 'Crayons et gommes', 'Feutres et marqueurs', 'Correcteurs'],
            'Matériel scolaire' => ['Cartables et trousses', 'Géométrie', 'Ardoises et craies', 'Calculatrices', 'Colle, ciseaux, scotch'],
            'Bureautique' => ['Papier ramette (A4, A3)', 'Cartouches et toners', 'Classement (classeurs, chemises)', 'Petit matériel de bureau', 'Registres et imprimés administratifs'],
        ];

        foreach ($arbre as $parent => $enfants) {
            $p = Categorie::firstOrCreate(['nom' => $parent, 'parent_id' => null]);
            foreach ($enfants as $enfant) {
                Categorie::firstOrCreate(['nom' => $enfant, 'parent_id' => $p->id]);
            }
        }

        Client::comptoir();
    }
}
