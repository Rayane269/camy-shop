<?php

namespace App\Models;

use App\Enums\TypeMouvement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MouvementStock extends Model
{
    protected $table = 'mouvements_stock';

    protected $fillable = [
        'produit_id', 'depot_id', 'type', 'quantite', 'cout_unitaire', 'stock_apres',
        'source_type', 'source_id', 'motif', 'user_id',
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeMouvement::class,
            'quantite' => 'decimal:3',
            'cout_unitaire' => 'decimal:2',
            'stock_apres' => 'decimal:3',
        ];
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class)->withTrashed();
    }

    public function depot(): BelongsTo
    {
        return $this->belongsTo(Depot::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
