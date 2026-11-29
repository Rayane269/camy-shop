<?php

namespace App\Models;

use App\Enums\TypeProduit;
use App\Enums\Unite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Produit extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'reference', 'code_barre', 'nom', 'description', 'categorie_id', 'marque_id', 'unite', 'type',
        'isbn', 'auteur', 'editeur', 'niveau', 'matiere', 'annee_edition',
        'prix_achat', 'prix_vente', 'prix_gros', 'qte_gros', 'seuil_alerte', 'image', 'actif',
    ];

    /** Valeurs par défaut (comme en base), disponibles dès la création. */
    protected $attributes = ['unite' => 'piece', 'type' => 'fourniture', 'actif' => true];

    protected function casts(): array
    {
        return [
            'unite' => Unite::class,
            'type' => TypeProduit::class,
            'prix_achat' => 'decimal:2',
            'prix_vente' => 'decimal:2',
            'prix_gros' => 'decimal:2',
            'qte_gros' => 'decimal:3',
            'seuil_alerte' => 'decimal:3',
            'annee_edition' => 'integer',
            'actif' => 'boolean',
        ];
    }

    public function categorie(): BelongsTo
    {
        return $this->belongsTo(Categorie::class);
    }

    public function marque(): BelongsTo
    {
        return $this->belongsTo(Marque::class);
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class);
    }

    public function mouvements(): HasMany
    {
        return $this->hasMany(MouvementStock::class);
    }

    /** Paquets, rames, cartons… (le stock reste compté à l'unité). */
    public function conditionnements(): HasMany
    {
        return $this->hasMany(Conditionnement::class)->orderBy('quantite');
    }

    /**
     * Prix unitaire pour une quantité donnée : le prix gros s'applique au client « tarif gros »
     * (revendeur, école) ou à partir de la quantité de gros définie sur le produit.
     */
    public function prixUnitaire(float $quantite = 1, bool $tarifGros = false): float
    {
        $gros = (float) $this->prix_gros;
        if ($gros > 0 && ($tarifGros || ((float) $this->qte_gros > 0 && $quantite >= (float) $this->qte_gros))) {
            return $gros;
        }

        return (float) $this->prix_vente;
    }

    /** Recherche par nom, référence, code-barre, ISBN ou auteur (caisse, listes scolaires). */
    public function scopeRecherche(Builder $query, string $terme): Builder
    {
        $terme = trim($terme);

        return $query->where(fn (Builder $q) => $q
            ->where('nom', 'like', "%{$terme}%")
            ->orWhere('reference', 'like', "%{$terme}%")
            ->orWhere('code_barre', $terme)
            ->orWhere('isbn', str_replace('-', '', $terme))
            ->orWhere('auteur', 'like', "%{$terme}%"));
    }

    /** Produit (ou conditionnement) correspondant à un code scanné : code-barre, ISBN ou référence. */
    public static function parCode(string $code): array
    {
        $code = trim($code);
        if ($code === '') {
            return [null, null];
        }

        if ($cond = Conditionnement::with('produit')->where('code_barre', $code)->first()) {
            return [$cond->produit, $cond];
        }
        // Étiquette imprimée par l'application pour un paquet sans code-barre : « C000004 »
        if (preg_match('/^C(\d{6})$/', $code, $m) && ($cond = Conditionnement::with('produit')->find((int) $m[1]))) {
            return [$cond->produit, $cond];
        }

        $isbn = str_replace('-', '', $code);
        $produit = static::where('code_barre', $code)
            ->orWhere('isbn', $isbn)
            ->orWhere('reference', $code)
            ->orderByRaw('CASE WHEN code_barre = ? THEN 0 ELSE 1 END', [$code])
            ->first();

        return [$produit, null];
    }

    /** Référence interne proposée pour un nouvel article : P00001, P00002… */
    public static function prochaineReference(): string
    {
        $n = (int) static::withTrashed()->where('reference', 'like', 'P%')
            ->pluck('reference')
            ->map(fn ($r) => ctype_digit(substr($r, 1)) ? (int) substr($r, 1) : 0)
            ->max();

        return 'P'.str_pad((string) ($n + 1), 5, '0', STR_PAD_LEFT);
    }

    /** Ligne secondaire affichée sous le nom : auteur et éditeur pour un livre, niveau pour une fourniture. */
    public function getSousTitreAttribute(): ?string
    {
        $morceaux = array_filter([$this->auteur, $this->editeur, $this->niveau]);

        return $morceaux ? implode(' · ', $morceaux) : null;
    }

    /** Ajoute la colonne « stock_total » (somme de tous les dépôts) à la requête. */
    public function scopeAvecStockTotal(Builder $query): Builder
    {
        return $query->withSum('stocks as stock_total', 'quantite');
    }

    /** Produits actifs dont le stock total est au niveau ou sous le seuil d'alerte. */
    public function scopeEnAlerte(Builder $query): Builder
    {
        return $query->where('actif', true)
            ->where('seuil_alerte', '>', 0)
            ->whereRaw('COALESCE((SELECT SUM(quantite) FROM stocks WHERE stocks.produit_id = produits.id), 0) <= produits.seuil_alerte');
    }

    public function stockTotal(): float
    {
        return (float) ($this->stock_total ?? $this->stocks()->sum('quantite'));
    }

    public function stockDans(Depot|int $depot): float
    {
        $id = $depot instanceof Depot ? $depot->id : $depot;

        return (float) ($this->stocks()->where('depot_id', $id)->value('quantite') ?? 0);
    }

    /** Marge brute en % sur le prix de vente. */
    public function getMargeAttribute(): ?float
    {
        if ((float) $this->prix_vente <= 0) {
            return null;
        }

        return round(((float) $this->prix_vente - (float) $this->prix_achat) / (float) $this->prix_vente * 100, 1);
    }
}
