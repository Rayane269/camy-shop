<?php

namespace App\Models;

use App\Models\Concerns\AvecNumero;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Vente extends Model
{
    use AvecNumero;

    public const PREFIXE_NUMERO = 'V';

    protected $fillable = [
        'numero', 'session_caisse_id', 'client_id', 'user_id', 'depot_id',
        'sous_total', 'remise', 'remise_pourcentage', 'total', 'total_retourne', 'montant_paye', 'montant_rembourse', 'monnaie_rendue', 'notes', 'date_echeance', 'reference_client',
    ];

    protected function casts(): array
    {
        return [
            'sous_total' => 'decimal:2',
            'remise' => 'decimal:2',
            'remise_pourcentage' => 'decimal:2',
            'total' => 'decimal:2',
            'total_retourne' => 'decimal:2',
            'montant_paye' => 'decimal:2',
            'montant_rembourse' => 'decimal:2',
            'monnaie_rendue' => 'decimal:2',
            'date_echeance' => 'date',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function depot(): BelongsTo
    {
        return $this->belongsTo(Depot::class);
    }

    public function sessionCaisse(): BelongsTo
    {
        return $this->belongsTo(SessionCaisse::class);
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(VenteLigne::class);
    }

    public function paiements(): HasMany
    {
        return $this->hasMany(Paiement::class);
    }

    public function devis(): HasOne
    {
        return $this->hasOne(Devis::class);
    }

    /** Vente faite au bureau (facture) plutôt qu'à la caisse. */
    public function estFactureBureau(): bool
    {
        return $this->session_caisse_id === null;
    }

    public function enRetard(): bool
    {
        return $this->resteDu() > 0 && $this->date_echeance && $this->date_echeance->isPast() && ! $this->date_echeance->isToday();
    }

    public function retours(): HasMany
    {
        return $this->hasMany(Retour::class);
    }

    /** Montant dû après retours. */
    public function netAPayer(): float
    {
        return round((float) $this->total - (float) $this->total_retourne, 2);
    }

    /** Ce que le client a réellement versé (paiements − remboursements). */
    public function payeNet(): float
    {
        return round((float) $this->montant_paye - (float) $this->montant_rembourse, 2);
    }

    public function resteDu(): float
    {
        return max(0, round($this->netAPayer() - $this->payeNet(), 2));
    }

    public function getResteDuAttribute(): float
    {
        return $this->resteDu();
    }

    public function getStatutAttribute(): string
    {
        return match (true) {
            (float) $this->total_retourne >= (float) $this->total && (float) $this->total > 0 => 'Retournée',
            $this->resteDu() <= 0 => 'Payée',
            $this->payeNet() > 0 => 'Partielle',
            default => 'À crédit',
        };
    }

    /** Nombre d'articles remis au client (un paquet ou une rame compte pour un). */
    public function nombreArticles(): float
    {
        return (float) $this->lignes->sum(fn (VenteLigne $l) => (float) $l->quantite);
    }

    /** Coût d'achat des articles vendus (non retournés) — pour la marge. */
    public function coutTotal(): float
    {
        return round($this->lignes->sum(fn (VenteLigne $l) => ((float) $l->quantite - (float) $l->quantite_retournee) * (float) $l->cout_unitaire), 2);
    }

    /** Ventes avec un reste à payer. */
    public function scopeACredit(Builder $query): Builder
    {
        return $query->whereRaw('(total - total_retourne) - (montant_paye - montant_rembourse) > 0.009');
    }
}
