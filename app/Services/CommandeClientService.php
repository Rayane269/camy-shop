<?php

namespace App\Services;

use App\Enums\ModePaiement;
use App\Enums\StatutCommandeClient;
use App\Models\Client;
use App\Models\CommandeClient;
use App\Models\Conditionnement;
use App\Models\Depot;
use App\Models\ListeScolaire;
use App\Models\Produit;
use App\Models\SessionCaisse;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Support\Facades\DB;

/**
 * Commandes clients : réservation de manuels pas encore arrivés, colis de rentrée préparé d'après la liste
 * de l'école, commande spéciale d'un livre. Le client verse des acomptes ; le stock ne sort qu'à la livraison.
 */
class CommandeClientService
{
    public function __construct(private AcompteService $acomptes, private CaisseService $caisse) {}

    /**
     * @param  array<int, array{produit_id:int, conditionnement_id?:int|null, quantite:float, prix_unitaire?:float|null}>  $lignes
     * @param  array{mode?:string|ModePaiement, montant?:float, reference?:string|null}|null  $acompte  premier versement
     */
    public function creer(
        Client $client,
        array $lignes,
        User $user,
        ?ListeScolaire $liste = null,
        ?\DateTimeInterface $datePrevue = null,
        ?string $notes = null,
        ?array $acompte = null,
        ?SessionCaisse $session = null,
    ): CommandeClient {
        if ($client->estComptoir()) {
            throw new CaisseException('Une commande doit être au nom d\'un client (nom et téléphone) pour le prévenir.');
        }

        return DB::transaction(function () use ($client, $lignes, $user, $liste, $datePrevue, $notes, $acompte, $session) {
            $commande = CommandeClient::create([
                'client_id' => $client->id,
                'user_id' => $user->id,
                'liste_scolaire_id' => $liste?->id,
                'statut' => StatutCommandeClient::EnCours,
                'date_prevue' => $datePrevue,
                'notes' => $notes,
            ]);

            $this->remplacerLignes($commande, $client, $lignes, $user);

            if ($acompte && (float) ($acompte['montant'] ?? 0) > 0) {
                $mode = $acompte['mode'] ?? ModePaiement::Especes;
                $this->acomptes->verser(
                    $client, (float) $acompte['montant'], $mode instanceof ModePaiement ? $mode : ModePaiement::from($mode),
                    $user, $session, $commande, $acompte['reference'] ?? null,
                );
            }

            return $commande->fresh(['lignes', 'acomptes']);
        });
    }

    /** Lignes de la commande à partir de la liste scolaire (articles du catalogue ; facultatifs sur demande). */
    public function lignesDepuisListe(ListeScolaire $liste, bool $avecFacultatifs = false): array
    {
        return $liste->lignes()->with('produit')->get()
            ->filter(fn ($l) => $l->produit && $l->produit->actif && ($avecFacultatifs || ! $l->facultatif))
            ->map(fn ($l) => ['produit_id' => $l->produit_id, 'quantite' => (float) $l->quantite])
            ->values()->all();
    }

    public function remplacerLignes(CommandeClient $commande, Client $client, array $lignes, User $user): void
    {
        if (empty($lignes)) {
            throw new CaisseException('La commande ne contient aucun article.');
        }

        $commande->lignes()->delete();
        foreach ($lignes as $l) {
            $produit = Produit::find($l['produit_id'] ?? null);
            $quantite = (float) ($l['quantite'] ?? 0);
            if (! $produit || $quantite <= 0) {
                throw new CaisseException('Article ou quantité invalide dans la commande.');
            }
            $cond = ! empty($l['conditionnement_id']) ? Conditionnement::where('produit_id', $produit->id)->find($l['conditionnement_id']) : null;

            // Prix du jour pour ce client ; un prix négocié ne peut venir que de l'admin / du gérant
            $prix = $client->prixPour($produit, $quantite, $cond);
            if (isset($l['prix_unitaire']) && $l['prix_unitaire'] !== '' && abs((float) $l['prix_unitaire'] - $prix) > 0.009) {
                if (! $user->estAdmin()) {
                    throw new CaisseException('Seuls l\'administrateur et le gérant peuvent modifier un prix.');
                }
                $prix = max(0, (float) $l['prix_unitaire']);
            }

            $commande->lignes()->create([
                'produit_id' => $produit->id,
                'conditionnement_id' => $cond?->id,
                'designation' => $cond?->designation() ?? $produit->nom,
                'quantite' => $quantite,
                'prix_unitaire' => $prix,
                'total' => round($quantite * $prix),
            ]);
        }
        $commande->recalculer();
    }

    public function marquerPrete(CommandeClient $commande): CommandeClient
    {
        if ($commande->statut !== StatutCommandeClient::EnCours) {
            throw new CaisseException("La commande {$commande->numero} est {$commande->statut->label()}.");
        }
        $commande->update(['statut' => StatutCommandeClient::Prete]);

        return $commande;
    }

    /** Annulation : les acomptes restent sur le compte du client (utilisables ou remboursables). */
    public function annuler(CommandeClient $commande): CommandeClient
    {
        if (! $commande->statut->ouverte()) {
            throw new CaisseException("La commande {$commande->numero} est {$commande->statut->label()}.");
        }
        $commande->update(['statut' => StatutCommandeClient::Annulee]);

        return $commande;
    }

    /**
     * Livraison facturée au bureau (école, administration) : facture avec l'acompte déjà versé,
     * le reste à l'échéance.
     */
    public function facturer(CommandeClient $commande, User $user, Depot $depot, ?\DateTimeInterface $echeance = null, ?string $referenceClient = null): Vente
    {
        $commande->loadMissing('lignes', 'client');
        $solde = max(0, $commande->client->soldeAcompte());

        return $this->caisse->facturer(
            $user, $commande->client, $depot,
            $commande->lignes->map(fn ($l) => [
                'produit_id' => $l->produit_id, 'conditionnement_id' => $l->conditionnement_id,
                'designation' => $l->designation, 'quantite' => (float) $l->quantite, 'prix_unitaire' => (float) $l->prix_unitaire,
            ])->all(),
            $solde > 0 ? [['mode' => ModePaiement::Acompte, 'montant' => min($solde, (float) $commande->total)]] : [],
            notes: "Commande {$commande->numero}",
            echeance: $echeance,
            referenceClient: $referenceClient,
            commande: $commande,
        );
    }
}
