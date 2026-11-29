<?php

namespace App\Services;

use App\Enums\StatutCommandeAchat;
use App\Enums\TypeMouvement;
use App\Models\CommandeAchat;
use App\Models\CommandeAchatLigne;
use App\Models\Depot;
use App\Models\Reception;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Achats fournisseurs : commande → réception(s) → entrée en stock au coût de revient réel.
 *
 * Coût de revient unitaire (KMF) = prix fournisseur × taux de change × coefficient d'approche,
 * où coefficient = (marchandises + transport + douane + transit + autres) / marchandises.
 */
class AchatService
{
    public function __construct(private StockService $stock) {}

    public function passerCommande(CommandeAchat $commande): CommandeAchat
    {
        if ($commande->statut !== StatutCommandeAchat::Brouillon) {
            throw new CaisseException('Seul un brouillon peut être passé en commande.');
        }
        if ($commande->lignes()->doesntExist()) {
            throw new CaisseException('Ajoutez au moins un article à la commande.');
        }
        if ((float) $commande->taux_change <= 0) {
            throw new CaisseException('Le taux de change doit être supérieur à zéro.');
        }

        $commande->update(['statut' => StatutCommandeAchat::Commandee]);

        return $commande;
    }

    /**
     * @param  array<int, float>  $quantites  [commande_achat_ligne_id => quantité reçue]
     */
    public function receptionner(
        CommandeAchat $commande,
        User $user,
        Depot $depot,
        array $quantites,
        ?string $referenceBl = null,
        ?\DateTimeInterface $date = null,
        ?string $notes = null,
    ): Reception {
        return DB::transaction(function () use ($commande, $user, $depot, $quantites, $referenceBl, $date, $notes) {
            $commande = CommandeAchat::with('lignes.produit')->whereKey($commande->id)->lockForUpdate()->firstOrFail();

            if (! $commande->statut->peutRecevoir()) {
                throw new CaisseException("La commande {$commande->numero} ne peut pas être réceptionnée ({$commande->statut->label()}).");
            }

            $quantites = array_filter(array_map('floatval', $quantites), fn ($q) => $q > 0);
            if (empty($quantites)) {
                throw new CaisseException('Indiquez au moins une quantité reçue.');
            }

            $coefficient = $commande->coefficientApproche();

            $reception = Reception::create([
                'commande_achat_id' => $commande->id,
                'depot_id' => $depot->id,
                'user_id' => $user->id,
                'date_reception' => $date ?? today(),
                'reference_bl' => $referenceBl,
                'coefficient_approche' => $coefficient,
                'notes' => $notes,
            ]);

            foreach ($quantites as $ligneId => $qte) {
                /** @var CommandeAchatLigne|null $ligne */
                $ligne = $commande->lignes->firstWhere('id', $ligneId);
                if (! $ligne) {
                    throw new CaisseException('Article introuvable dans cette commande.');
                }
                if ($qte > $ligne->resteARecevoir() + 0.0001) {
                    throw new CaisseException("« {$ligne->produit->nom} » : il ne reste que {$ligne->resteARecevoir()} à recevoir.");
                }

                $cout = round((float) $ligne->prix_unitaire * (float) $commande->taux_change * $coefficient, 2);

                $reception->lignes()->create([
                    'commande_achat_ligne_id' => $ligne->id,
                    'produit_id' => $ligne->produit_id,
                    'quantite' => $qte,
                    'cout_unitaire' => $cout,
                ]);

                $this->stock->mouvement(
                    $ligne->produit, $depot, TypeMouvement::Entree, $qte, $cout,
                    motif: "Réception {$commande->numero}".($referenceBl ? " (BL {$referenceBl})" : ''),
                    source: $reception,
                );

                $ligne->increment('quantite_recue', $qte);
            }

            $commande->load('lignes');
            $toutRecu = $commande->lignes->every(fn (CommandeAchatLigne $l) => $l->resteARecevoir() <= 0);
            $commande->update(['statut' => $toutRecu ? StatutCommandeAchat::Recue : StatutCommandeAchat::Partielle]);

            return $reception->fresh('lignes');
        });
    }

    public function annuler(CommandeAchat $commande): void
    {
        if ($commande->receptions()->exists()) {
            throw new CaisseException('Impossible d\'annuler : des marchandises ont déjà été reçues.');
        }

        $commande->update(['statut' => StatutCommandeAchat::Annulee]);
    }
}
