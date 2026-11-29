<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employe extends Model
{
    protected $fillable = ['nom', 'telephone', 'poste', 'user_id', 'salaire_base', 'date_embauche', 'actif', 'notes'];

    protected function casts(): array
    {
        return [
            'salaire_base' => 'decimal:2',
            'date_embauche' => 'date',
            'actif' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pointages(): HasMany
    {
        return $this->hasMany(Pointage::class);
    }

    public function avances(): HasMany
    {
        return $this->hasMany(Avance::class);
    }

    public function paies(): HasMany
    {
        return $this->hasMany(Paie::class);
    }

    public function scopeActifs(Builder $query): Builder
    {
        return $query->where('actif', true)->orderBy('nom');
    }

    /** Avances pas encore retenues sur un salaire. */
    public function avancesEnCours(): float
    {
        return round((float) $this->avances()->whereNull('paie_id')->sum('montant'), 2);
    }
}
