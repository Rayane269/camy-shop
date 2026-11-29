<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Quantité en cache par produit/dépôt. Lecture seule hors de StockService.
 */
class Stock extends Model
{
    protected $fillable = ['produit_id', 'depot_id', 'quantite'];

    protected function casts(): array
    {
        return ['quantite' => 'decimal:3'];
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class);
    }

    public function depot(): BelongsTo
    {
        return $this->belongsTo(Depot::class);
    }
}
