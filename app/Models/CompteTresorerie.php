<?php

namespace App\Models;

use App\Enums\ModePaiement;
use App\Enums\TypeCompte;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompteTresorerie extends Model
{
    protected $table = 'comptes_tresorerie';

    protected $fillable = ['nom', 'type', 'modes', 'solde_initial', 'solde_initial_au', 'numero', 'actif', 'ordre'];

    protected function casts(): array
    {
        return [
            'type' => TypeCompte::class,
            'modes' => 'array',
            'solde_initial' => 'decimal:2',
            'solde_initial_au' => 'date',
            'actif' => 'boolean',
        ];
    }

    public function operations(): HasMany
    {
        return $this->hasMany(OperationTresorerie::class, 'compte_id');
    }

    public function scopeActifs(Builder $query): Builder
    {
        return $query->where('actif', true)->orderBy('ordre')->orderBy('id');
    }

    /** Compte qui reçoit l'argent d'un mode de paiement (espèces → caisse, MVola → MVola…). */
    public static function pourMode(ModePaiement $mode): self
    {
        $comptes = static::query()->orderBy('actif', 'desc')->orderBy('ordre')->orderBy('id')->get();

        return $comptes->first(fn (self $c) => in_array($mode->value, $c->modes ?? [], true))
            ?? $comptes->first(fn (self $c) => $c->type === ($mode === ModePaiement::Especes ? TypeCompte::Especes : TypeCompte::Banque))
            ?? $comptes->firstOrFail();
    }

    public static function caisse(): self
    {
        return static::pourMode(ModePaiement::Especes);
    }

    /** Solde à la fin de la journée donnée (aujourd'hui par défaut). */
    public function solde(?\DateTimeInterface $au = null): float
    {
        $mouvements = $this->operations()
            ->when($au, fn (Builder $query) => $query->whereDate('date_operation', '<=', $au))
            ->sum('montant');

        return round((float) $this->solde_initial + (float) $mouvements, 2);
    }

    public function getSoldeAttribute(): float
    {
        return $this->solde();
    }
}
