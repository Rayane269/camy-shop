<?php

namespace Database\Factories;

use App\Models\Produit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Produit> */
class ProduitFactory extends Factory
{
    protected $model = Produit::class;

    public function definition(): array
    {
        return [
            'reference' => strtoupper($this->faker->unique()->bothify('PRD-####')),
            'nom' => $this->faker->words(3, true),
            'unite' => 'piece',
            'prix_vente' => 10000,
            'seuil_alerte' => 2,
        ];
    }

    public function auMetre(): static
    {
        return $this->state(['unite' => 'metre', 'prix_vente' => 1000]);
    }
}
