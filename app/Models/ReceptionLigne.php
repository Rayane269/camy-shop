<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceptionLigne extends Model
{
    protected $fillable = ['reception_id', 'commande_achat_ligne_id', 'produit_id', 'quantite', 'cout_unitaire'];

    protected function casts(): array
    {
        return ['quantite' => 'decimal:3', 'cout_unitaire' => 'decimal:2'];
    }

    public function reception(): BelongsTo
    {
        return $this->belongsTo(Reception::class);
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class)->withTrashed();
    }
}
