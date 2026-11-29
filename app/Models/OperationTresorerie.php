<?php

namespace App\Models;

use App\Enums\CategorieOperation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Une entrée (+) ou sortie (−) d'argent sur un compte. Ne se modifie pas : on l'annule par une contre-opération. */
class OperationTresorerie extends Model
{
    protected $table = 'operations_tresorerie';

    protected $fillable = [
        'compte_id', 'date_operation', 'montant', 'categorie', 'libelle', 'reference', 'source_type', 'source_id',
        'session_caisse_id', 'fournisseur_id', 'transfert_id', 'annule_operation_id', 'justificatif', 'user_id',
    ];

    protected function casts(): array
    {
        return [
            'date_operation' => 'date',
            'montant' => 'decimal:2',
            'categorie' => CategorieOperation::class,
        ];
    }

    public function compte(): BelongsTo
    {
        return $this->belongsTo(CompteTresorerie::class, 'compte_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fournisseur(): BelongsTo
    {
        return $this->belongsTo(Fournisseur::class);
    }

    public function sessionCaisse(): BelongsTo
    {
        return $this->belongsTo(SessionCaisse::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function operationAnnulee(): BelongsTo
    {
        return $this->belongsTo(self::class, 'annule_operation_id');
    }

    public function annulation(): HasOne
    {
        return $this->hasOne(self::class, 'annule_operation_id');
    }

    public function estEntree(): bool
    {
        return (float) $this->montant > 0;
    }

    /** Saisie à la main (dépense, transfert, apport…) : peut être annulée. Les automatiques suivent la vente. */
    public function estManuelle(): bool
    {
        return $this->source_type === null || $this->source_type === CommandeAchat::class;
    }

    public function peutEtreAnnulee(): bool
    {
        return $this->estManuelle() && $this->annule_operation_id === null && ! $this->annulation()->exists();
    }

    public function scopeEntre(Builder $query, $du, $au): Builder
    {
        return $query->whereDate('date_operation', '>=', $du)->whereDate('date_operation', '<=', $au);
    }

    /** Dépenses réelles (charges), annulations déduites. */
    public function scopeDepenses(Builder $query): Builder
    {
        return $query->whereIn('categorie', array_keys(CategorieOperation::depenses()));
    }
}
