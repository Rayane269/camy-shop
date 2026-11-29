<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Avance extends Model
{
    protected $fillable = ['employe_id', 'date', 'montant', 'motif', 'compte_id', 'operation_id', 'paie_id', 'user_id'];

    protected function casts(): array
    {
        return ['date' => 'date', 'montant' => 'decimal:2'];
    }

    public function employe(): BelongsTo
    {
        return $this->belongsTo(Employe::class);
    }

    public function paie(): BelongsTo
    {
        return $this->belongsTo(Paie::class);
    }
}
