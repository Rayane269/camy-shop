<?php

namespace App\Models;

use App\Enums\StatutPresence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pointage extends Model
{
    protected $fillable = ['employe_id', 'date', 'statut', 'arrivee', 'depart', 'note', 'saisi_par'];

    protected function casts(): array
    {
        return ['date' => 'date', 'statut' => StatutPresence::class];
    }

    public function employe(): BelongsTo
    {
        return $this->belongsTo(Employe::class);
    }

    public function estAutomatique(): bool
    {
        return $this->saisi_par === null;
    }
}
