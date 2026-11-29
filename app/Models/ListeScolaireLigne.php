<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListeScolaireLigne extends Model
{
    protected $fillable = ['liste_scolaire_id', 'produit_id', 'designation', 'quantite', 'facultatif', 'ordre'];

    protected function casts(): array
    {
        return [
            'quantite' => 'decimal:3',
            'facultatif' => 'boolean',
        ];
    }

    public function liste(): BelongsTo
    {
        return $this->belongsTo(ListeScolaire::class, 'liste_scolaire_id');
    }

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class)->withTrashed();
    }
}
