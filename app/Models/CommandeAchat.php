<?php

namespace App\Models;

use App\Enums\CategorieOperation;
use App\Enums\StatutCommandeAchat;
use App\Models\Concerns\AvecNumero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class CommandeAchat extends Model
{
    use AvecNumero;

    public const PREFIXE_NUMERO = 'CA';

    protected $table = 'commandes_achat';

    protected $fillable = [
        'numero', 'fournisseur_id', 'user_id', 'statut', 'date_commande', 'date_livraison_prevue',
        'reference_fournisseur', 'devise', 'taux_change',
        'frais_transport', 'frais_douane', 'frais_transit', 'frais_autres', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'statut' => StatutCommandeAchat::class,
            'date_commande' => 'date',
            'date_livraison_prevue' => 'date',
            'taux_change' => 'decimal:4',
            'frais_transport' => 'decimal:2',
            'frais_douane' => 'decimal:2',
            'frais_transit' => 'decimal:2',
            'frais_autres' => 'decimal:2',
        ];
    }

    public function fournisseur(): BelongsTo
    {
        return $this->belongsTo(Fournisseur::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(CommandeAchatLigne::class);
    }

    public function receptions(): HasMany
    {
        return $this->hasMany(Reception::class);
    }

    /** Valeur des marchandises en devise du fournisseur. */
    public function totalDevise(): float
    {
        return round($this->lignes->sum(fn (CommandeAchatLigne $l) => (float) $l->quantite * (float) $l->prix_unitaire), 4);
    }

    /** Valeur des marchandises convertie en KMF. */
    public function totalMarchandisesKmf(): float
    {
        return round($this->totalDevise() * (float) $this->taux_change, 2);
    }

    public function totalFrais(): float
    {
        return (float) $this->frais_transport + (float) $this->frais_douane + (float) $this->frais_transit + (float) $this->frais_autres;
    }

    /**
     * Coefficient d'approche : (marchandises + frais) / marchandises.
     * Ex. 1,18 → chaque article coûte 18 % de plus que son prix fournisseur une fois au magasin.
     */
    public function coefficientApproche(): float
    {
        $marchandises = $this->totalMarchandisesKmf();

        return $marchandises > 0 ? round(($marchandises + $this->totalFrais()) / $marchandises, 4) : 1.0;
    }

    public function paiements(): MorphMany
    {
        return $this->morphMany(OperationTresorerie::class, 'source')->where('categorie', CategorieOperation::AchatFournisseur);
    }

    /** Déjà réglé au fournisseur (KMF). */
    public function montantPaye(): float
    {
        return round(-(float) $this->paiements()->sum('montant'), 2);
    }

    /** Reste dû au fournisseur pour les marchandises (les frais se paient à part, en dépenses). */
    public function resteAPayer(): float
    {
        return max(0, round($this->totalMarchandisesKmf() - $this->montantPaye(), 2));
    }

    public function coutDeRevientTotal(): float
    {
        return round($this->totalMarchandisesKmf() + $this->totalFrais(), 2);
    }
}
