<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VenteLigne extends Model
{
    protected $fillable = [
        'vente_id', 'produit_id', 'conditionnement_id', 'facteur', 'designation', 'quantite', 'quantite_retournee',
        'prix_unitaire', 'cout_unitaire', 'total',
    ];

    protected function casts(): array
    {
        return [
            'facteur' => 'decimal:3',
            'quantite' => 'decimal:3',
            'quantite_retournee' => 'decimal:3',
            'prix_unitaire' => 'decimal:2',
            'cout_unitaire' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function vente(): BelongsTo
    {
        return $this->belongsTo(Vente::class);
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class)->withTrashed();
    }

    public function conditionnement(): BelongsTo
    {
        return $this->belongsTo(Conditionnement::class);
    }

    public function quantiteRetournable(): float
    {
        return round((float) $this->quantite - (float) $this->quantite_retournee, 3);
    }
}
