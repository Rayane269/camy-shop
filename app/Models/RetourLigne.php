<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RetourLigne extends Model
{
    protected $fillable = ['retour_id', 'vente_ligne_id', 'quantite', 'total'];

    protected function casts(): array
    {
        return ['quantite' => 'decimal:3', 'total' => 'decimal:2'];
    }

    public function retour(): BelongsTo
    {
        return $this->belongsTo(Retour::class);
    }

    public function venteLigne(): BelongsTo
    {
        return $this->belongsTo(VenteLigne::class);
    }
}
