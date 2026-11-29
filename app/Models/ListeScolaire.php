<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Liste de fournitures et de manuels d'une classe, pour une école et une année scolaire.
 * À la caisse, un parent apporte la liste : on la charge d'un clic dans le panier
 * (ou on en fait une commande / un colis payé par acomptes).
 */
class ListeScolaire extends Model
{
    protected $table = 'listes_scolaires';

    /** Niveaux du système éducatif comorien (préscolaire, primaire, collège, lycée). */
    public const NIVEAUX = [
        'Maternelle', 'CP', 'CE1', 'CE2', 'CM1', 'CM2',
        '6e', '5e', '4e', '3e',
        '2nde', '1re A', '1re C', '1re D', 'Tle A', 'Tle C', 'Tle D', 'Tle G',
        'Université',
    ];

    protected $fillable = ['ecole', 'niveau', 'annee_scolaire', 'client_id', 'notes', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    /** Année scolaire en cours : de septembre à juillet (« 2026-2027 »). Les listes se préparent dès août. */
    public static function anneeEnCours(): string
    {
        if ($annee = config('boutique.annee_scolaire')) {
            return $annee;
        }
        $debut = now()->month >= 8 ? now()->year : now()->year - 1;

        return $debut.'-'.($debut + 1);
    }

    public static function anneeSuivante(string $annee): string
    {
        $debut = (int) substr($annee, 0, 4) + 1;

        return $debut.'-'.($debut + 1);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(ListeScolaireLigne::class)->orderBy('ordre')->orderBy('id');
    }

    public function commandes(): HasMany
    {
        return $this->hasMany(CommandeClient::class);
    }

    public function scopeActives(Builder $query): Builder
    {
        return $query->where('actif', true);
    }

    public function getTitreAttribute(): string
    {
        return "{$this->ecole} — {$this->niveau} ({$this->annee_scolaire})";
    }

    /** Prix de la liste complète pour ce client (articles facultatifs exclus sauf demande). */
    public function prixPour(?Client $client = null, bool $avecFacultatifs = false): float
    {
        $client ??= Client::comptoir();

        return $this->lignes->load('produit')
            ->filter(fn (ListeScolaireLigne $l) => $l->produit && ($avecFacultatifs || ! $l->facultatif))
            ->sum(fn (ListeScolaireLigne $l) => round((float) $l->quantite * $client->prixPour($l->produit, (float) $l->quantite)));
    }

    /** Lignes qui manquent au catalogue ou en stock (pour préparer les commandes avant la rentrée). */
    public function manquants(Depot $depot): array
    {
        return $this->lignes->load('produit')->map(function (ListeScolaireLigne $l) use ($depot) {
            $dispo = $l->produit ? $l->produit->stockDans($depot) : 0;

            return $l->produit && $dispo >= (float) $l->quantite ? null : [
                'designation' => $l->designation,
                'raison' => $l->produit ? 'stock : '.rtrim(rtrim(number_format($dispo, 3, ',', ' '), '0'), ',') : 'pas au catalogue',
            ];
        })->filter()->values()->all();
    }
}
