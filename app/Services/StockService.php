<?php

namespace App\Services;

use App\Enums\TypeMouvement;
use App\Models\Depot;
use App\Models\MouvementStock;
use App\Models\Produit;
use App\Models\Stock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Seul point d'entrée pour modifier le stock.
 * Chaque appel écrit une ligne dans mouvements_stock et met à jour le cache « stocks »,
 * dans une transaction avec verrou de ligne (pas de stock négatif en cas de ventes simultanées).
 */
class StockService
{
    /**
     * @param  float  $quantite  quantité positive ; le sens vient du type de mouvement
     * @param  float|null  $coutUnitaire  coût d'achat unitaire (KMF), requis pour une entrée fournisseur
     */
    public function mouvement(
        Produit $produit,
        Depot $depot,
        TypeMouvement $type,
        float $quantite,
        ?float $coutUnitaire = null,
        ?string $motif = null,
        ?Model $source = null,
        bool $autoriserNegatif = false,
    ): MouvementStock {
        if ($quantite <= 0) {
            throw new InvalidArgumentException('La quantité doit être supérieure à zéro.');
        }

        if (! $produit->unite->decimale() && floor($quantite) != $quantite) {
            throw new InvalidArgumentException("« {$produit->nom} » se vend à l'unité : quantité entière obligatoire.");
        }

        if ($type->recalculeCump() && $coutUnitaire === null) {
            throw new InvalidArgumentException('Le coût unitaire est obligatoire pour une entrée.');
        }

        return DB::transaction(function () use ($produit, $depot, $type, $quantite, $coutUnitaire, $motif, $source, $autoriserNegatif) {
            // Verrou sur le produit : sérialise les mouvements d'un même produit (CUMP + stock)
            $produit = Produit::withTrashed()->whereKey($produit->id)->lockForUpdate()->firstOrFail();

            Stock::firstOrCreate(['produit_id' => $produit->id, 'depot_id' => $depot->id], ['quantite' => 0]);
            $stock = Stock::where('produit_id', $produit->id)->where('depot_id', $depot->id)->lockForUpdate()->first();

            $delta = $type->sens() * $quantite;
            $nouveau = round((float) $stock->quantite + $delta, 3);

            if ($nouveau < 0 && ! $autoriserNegatif) {
                throw new StockInsuffisantException(sprintf(
                    'Stock insuffisant pour « %s » au dépôt %s : disponible %s, demandé %s.',
                    $produit->nom, $depot->nom, $this->format((float) $stock->quantite), $this->format($quantite),
                ));
            }

            if ($type->recalculeCump()) {
                $this->recalculerCump($produit, $quantite, $coutUnitaire);
            }

            $stock->update(['quantite' => $nouveau]);

            return MouvementStock::create([
                'produit_id' => $produit->id,
                'depot_id' => $depot->id,
                'type' => $type,
                'quantite' => $delta,
                'cout_unitaire' => $coutUnitaire ?? $produit->prix_achat,
                'stock_apres' => $nouveau,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'motif' => $motif,
                'user_id' => auth()->id(),
            ]);
        });
    }

    /** Déplace une quantité d'un dépôt à un autre (deux mouvements liés). */
    public function transferer(Produit $produit, Depot $de, Depot $vers, float $quantite, ?string $motif = null): void
    {
        if ($de->is($vers)) {
            throw new InvalidArgumentException('Les dépôts de départ et d\'arrivée doivent être différents.');
        }

        DB::transaction(function () use ($produit, $de, $vers, $quantite, $motif) {
            $this->mouvement($produit, $de, TypeMouvement::TransfertSortie, $quantite, motif: $motif ?? "Vers {$vers->nom}");
            $this->mouvement($produit, $vers, TypeMouvement::TransfertEntree, $quantite, motif: $motif ?? "Depuis {$de->nom}");
        });
    }

    /**
     * Inventaire : fixe la quantité comptée et enregistre l'écart comme ajustement.
     * Retourne null si aucun écart.
     */
    public function inventorier(Produit $produit, Depot $depot, float $quantiteComptee, ?string $motif = null): ?MouvementStock
    {
        $actuel = $produit->stockDans($depot);
        $ecart = round($quantiteComptee - $actuel, 3);

        if ($ecart == 0.0) {
            return null;
        }

        return $this->mouvement(
            $produit,
            $depot,
            $ecart > 0 ? TypeMouvement::AjustementPlus : TypeMouvement::AjustementMoins,
            abs($ecart),
            motif: $motif ?? 'Inventaire',
        );
    }

    /** Coût unitaire moyen pondéré, calculé sur le stock tous dépôts confondus. */
    private function recalculerCump(Produit $produit, float $quantiteEntree, float $coutEntree): void
    {
        $stockAvant = max(0, (float) Stock::where('produit_id', $produit->id)->sum('quantite'));
        $cumpAvant = (float) $produit->prix_achat;

        $cump = $stockAvant > 0
            ? (($stockAvant * $cumpAvant) + ($quantiteEntree * $coutEntree)) / ($stockAvant + $quantiteEntree)
            : $coutEntree;

        $produit->update(['prix_achat' => round($cump, 2)]);
    }

    private function format(float $q): string
    {
        return rtrim(rtrim(number_format($q, 3, ',', ' '), '0'), ',');
    }
}
