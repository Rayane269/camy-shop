<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommandeClientLigne extends Model
{
    protected $fillable = ['commande_client_id', 'produit_id', 'conditionnement_id', 'designation', 'quantite', 'prix_unitaire', 'total'];

    protected function casts(): array
    {
        return [
            'quantite' => 'decimal:3',
            'prix_unitaire' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function commande(): BelongsTo
    {
        return $this->belongsTo(CommandeClient::class, 'commande_client_id');
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class)->withTrashed();
    }

    public function conditionnement(): BelongsTo
    {
        return $this->belongsTo(Conditionnement::class);
    }

    /** Unités nécessaires en stock (un paquet de 10 = 10 unités). */
    public function unites(): float
    {
        return (float) $this->quantite * (float) ($this->conditionnement?->quantite ?? 1);
    }
}
