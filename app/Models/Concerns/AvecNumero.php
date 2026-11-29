<?php

namespace App\Models\Concerns;

/**
 * Numéro lisible attribué à la création : PREFIXE + année sur 2 chiffres + id (ex. D26-000042).
 * Le modèle définit la constante PREFIXE_NUMERO.
 */
trait AvecNumero
{
    protected static function bootAvecNumero(): void
    {
        static::created(function ($modele) {
            $modele->updateQuietly([
                'numero' => sprintf('%s%s-%06d', static::PREFIXE_NUMERO, $modele->created_at->format('y'), $modele->id),
            ]);
        });
    }
}
