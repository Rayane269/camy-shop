<?php

namespace App\Models;

use App\Enums\StatutCommandeClient;
use App\Enums\TypeAcompte;
use App\Models\Concerns\AvecNumero;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Réservation de manuels, colis de rentrée ou commande spéciale, payée par acomptes et livrée plus tard. */
class CommandeClient extends Model
{
    use AvecNumero;

    public const PREFIXE_NUMERO = 'R';

    protected $table = 'commandes_clients';

    protected $fillable = [
        'numero', 'client_id', 'user_id', 'liste_scolaire_id', 'statut', 'date_prevue', 'total', 'notes', 'vente_id',
    ];

    protected function casts(): array
    {
        return [
            'statut' => StatutCommandeClient::class,
            'date_prevue' => 'date',
            'total' => 'decimal:2',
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

    public function liste(): BelongsTo
    {
        return $this->belongsTo(ListeScolaire::class, 'liste_scolaire_id');
    }

    public function vente(): BelongsTo
    {
        return $this->belongsTo(Vente::class);
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(CommandeClientLigne::class)->orderBy('id');
    }

    public function acomptes(): HasMany
    {
        return $this->hasMany(Acompte::class)->orderBy('id');
    }

    /** Argent versé pour cette commande (versements). */
    public function acompteVerse(): float
    {
        return round((float) $this->acomptes()->where('type', TypeAcompte::Versement)->sum('montant'), 2);
    }

    /** Ce qu'il restera à payer à la livraison. */
    public function resteAPayer(): float
    {
        return max(0, round((float) $this->total - $this->acompteVerse(), 2));
    }

    public function scopeOuvertes(Builder $query): Builder
    {
        return $query->whereIn('statut', [StatutCommandeClient::EnCours, StatutCommandeClient::Prete]);
    }

    public function recalculer(): void
    {
        $total = 0;
        foreach ($this->lignes()->get() as $l) {
            $t = round((float) $l->quantite * (float) $l->prix_unitaire);
            if ((float) $l->total !== (float) $t) {
                $l->updateQuietly(['total' => $t]);
            }
            $total += $t;
        }
        $this->updateQuietly(['total' => $total]);
    }
}
