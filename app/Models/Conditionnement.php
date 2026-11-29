<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Paquet, rame, carton… d'un produit : nombre d'unités, code-barre et prix propres. */
class Conditionnement extends Model
{
    protected $fillable = ['produit_id', 'nom', 'quantite', 'code_barre', 'prix_vente', 'prix_gros'];

    protected function casts(): array
    {
        return [
            'quantite' => 'decimal:3',
            'prix_vente' => 'decimal:2',
            'prix_gros' => 'decimal:2',
        ];
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class)->withTrashed();
    }

    public function prix(bool $tarifGros = false): float
    {
        return $tarifGros && (float) $this->prix_gros > 0 ? (float) $this->prix_gros : (float) $this->prix_vente;
    }

    /** « Cahier 96 pages — Paquet de 10 » */
    public function designation(): string
    {
        return $this->produit->nom.' — '.$this->nom;
    }
}
