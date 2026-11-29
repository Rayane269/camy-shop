<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommandeAchatLigne extends Model
{
    protected $fillable = ['commande_achat_id', 'produit_id', 'quantite', 'prix_unitaire', 'quantite_recue'];

    protected function casts(): array
    {
        return ['quantite' => 'decimal:3', 'prix_unitaire' => 'decimal:4', 'quantite_recue' => 'decimal:3'];
    }

    public function commande(): BelongsTo
    {
        return $this->belongsTo(CommandeAchat::class, 'commande_achat_id');
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class)->withTrashed();
    }

    public function resteARecevoir(): float
    {
        return max(0, round((float) $this->quantite - (float) $this->quantite_recue, 3));
    }
}
