<?php

namespace App\Services;

use App\Enums\ModePaiement;
use App\Enums\StatutCommandeClient;
use App\Enums\TypeMouvement;
use App\Jobs\EnvoyerRapportCloture;
use App\Models\Client;
use App\Models\CommandeClient;
use App\Models\Conditionnement;
use App\Models\Depot;
use App\Models\Paiement;
use App\Models\Produit;
use App\Models\Retour;
use App\Models\SessionCaisse;
use App\Models\User;
use App\Models\Vente;
use App\Models\VenteLigne;
use Illuminate\Support\Facades\DB;

/**
 * Toutes les opérations de caisse : ouverture, vente, encaissement d'un crédit, retour, clôture.
 * Les montants sont toujours recalculés ici, côté serveur (jamais confiance aux totaux envoyés par l'écran).
 */
class CaisseService
{
    public function __construct(private StockService $stock, private AcompteService $acomptes) {}

    // ------------------------------------------------------------------ session

    public function ouvrir(User $user, Depot $depot, float $fondInitial): SessionCaisse
    {
        if (! $user->peutEncaisser()) {
            throw new CaisseException('Vous n\'avez pas accès à la caisse.');
        }

        if (SessionCaisse::ouvertePour($user)) {
            throw new CaisseException('Vous avez déjà une caisse ouverte.');
        }

        if ($fondInitial < 0) {
            throw new CaisseException('Le fond de caisse ne peut pas être négatif.');
        }

        return SessionCaisse::create([
            'user_id' => $user->id,
            'depot_id' => $depot->id,
            'ouverte_le' => now(),
            'fond_initial' => round($fondInitial),
        ]);
    }

    public function cloturer(SessionCaisse $session, float $especesComptees, ?string $notes = null): SessionCaisse
    {
        return DB::transaction(function () use ($session, $especesComptees, $notes) {
            $session = SessionCaisse::whereKey($session->id)->lockForUpdate()->firstOrFail();

            if (! $session->estOuverte()) {
                throw new CaisseException('Cette caisse est déjà clôturée.');
            }

            $attendues = $session->especesAttendues();

            $session->update([
                'fermee_le' => now(),
                'especes_attendues' => $attendues,
                'especes_comptees' => round($especesComptees),
                'ecart' => round($especesComptees - $attendues),
                'notes' => $notes,
            ]);

            // Email au patron, mis en file d'attente : part dès qu'internet est disponible
            EnvoyerRapportCloture::dispatch($session)->afterCommit();

            return $session;
        });
    }

    // ------------------------------------------------------------------ vente

    /**
     * Vente à la caisse (session ouverte obligatoire).
     *
     * @param  array<int, array{produit_id:int, conditionnement_id?:int|null, quantite:float, prix_unitaire?:float|null}>  $lignes
     * @param  array<int, array{mode:string|ModePaiement, montant:float, reference?:string|null}>  $paiements
     */
    public function vendre(
        SessionCaisse $session,
        User $vendeur,
        Client $client,
        array $lignes,
        array $paiements,
        float $remise = 0,
        ?string $notes = null,
        ?CommandeClient $commande = null, // livraison d'une commande / d'un colis réservé
        ?float $remisePourcentage = null, // remise choisie à la caisse (5, 10, 15… %) : remplace $remise
    ): Vente {
        $this->verifierSessionOuverte($session);

        return $this->enregistrerVente($session, $session->depot, $vendeur, $client, $lignes, $paiements, $remise, $notes, commande: $commande, remisePourcentage: $remisePourcentage);
    }

    /**
     * Facture établie au bureau (admin / gérant) : lignes libres autorisées (main d'œuvre, transport…),
     * prix négociés, échéance de paiement, et dépassement du plafond de crédit possible.
     * Les espèces éventuelles (acompte) exigent une caisse ouverte.
     *
     * @param  array<int, array{produit_id?:int|null, designation?:string, quantite:float, prix_unitaire?:float|null}>  $lignes
     */
    public function facturer(
        User $vendeur,
        Client $client,
        Depot $depot,
        array $lignes,
        array $paiements = [],
        float $remise = 0,
        ?string $notes = null,
        ?\DateTimeInterface $echeance = null,
        ?SessionCaisse $session = null,
        bool $verifierDroits = true, // false quand l'appelant a déjà contrôlé les droits
        bool $sortirStock = true,
        ?string $referenceClient = null, // n° de bon de commande de l'administration / de l'école
        ?CommandeClient $commande = null,
    ): Vente {
        if ($verifierDroits && ! $vendeur->estAdmin()) {
            throw new CaisseException('Seuls l\'administrateur et le gérant peuvent établir une facture.');
        }

        if ($session) {
            $this->verifierSessionOuverte($session);
        }

        return $this->enregistrerVente(
            $session, $depot, $vendeur, $client, $lignes, $paiements, $remise, $notes,
            bureau: true, echeance: $echeance, sortirStock: $sortirStock, referenceClient: $referenceClient, commande: $commande,
        );
    }

    private function enregistrerVente(
        ?SessionCaisse $session,
        Depot $depot,
        User $vendeur,
        Client $client,
        array $lignes,
        array $paiements,
        float $remise,
        ?string $notes,
        bool $bureau = false,
        ?\DateTimeInterface $echeance = null,
        bool $sortirStock = true,
        ?string $referenceClient = null,
        ?CommandeClient $commande = null,
        ?float $remisePourcentage = null,
    ): Vente {
        if (empty($lignes)) {
            throw new CaisseException('Le panier est vide.');
        }

        return DB::transaction(function () use ($session, $depot, $vendeur, $client, $lignes, $paiements, $remise, $notes, $bureau, $echeance, $sortirStock, $referenceClient, $commande, $remisePourcentage) {
            if ($commande) {
                $commande = CommandeClient::whereKey($commande->id)->lockForUpdate()->firstOrFail();
                if (! $commande->statut->ouverte()) {
                    throw new CaisseException("La commande {$commande->numero} est déjà {$commande->statut->label()}.");
                }
                if ($commande->client_id !== $client->id) {
                    throw new CaisseException("La commande {$commande->numero} appartient à un autre client.");
                }
            }

            // Livraison d'une commande : le prix convenu à la réservation est tenu, même si le catalogue a changé
            $prixConvenus = $commande
                ? $commande->lignes()->get()->mapWithKeys(fn ($l) => [$l->produit_id.'-'.($l->conditionnement_id ?? 0) => (float) $l->prix_unitaire])->all()
                : [];

            // 1. Lignes : prix recalculés côté serveur
            $lignesPreparees = [];
            foreach ($lignes as $l) {
                $quantite = (float) ($l['quantite'] ?? 0);
                $prixDemande = isset($l['prix_unitaire']) && $l['prix_unitaire'] !== '' ? (float) $l['prix_unitaire'] : null;

                // Ligne libre (sans produit : transport, frais de livraison…) : uniquement au bureau
                if (empty($l['produit_id'])) {
                    $designation = trim((string) ($l['designation'] ?? ''));
                    if (! $bureau || $designation === '' || $prixDemande === null) {
                        throw new CaisseException('Ligne invalide : choisissez un produit.');
                    }
                    if ($quantite <= 0 || $prixDemande < 0) {
                        throw new CaisseException("Quantité ou prix invalide pour « {$designation} ».");
                    }
                    $lignesPreparees[] = ['produit' => null, 'designation' => $designation, 'quantite' => $quantite, 'prix' => $prixDemande, 'total' => round($quantite * $prixDemande), 'conditionnement' => null, 'facteur' => 1.0];

                    continue;
                }

                $produit = Produit::find($l['produit_id']);
                if (! $produit || ! $produit->actif) {
                    throw new CaisseException('Produit introuvable ou désactivé.');
                }
                if ($quantite <= 0) {
                    throw new CaisseException("Quantité invalide pour « {$produit->nom} ».");
                }

                // Paquet, rame, carton… : prix du conditionnement, stock sorti à l'unité (quantité × contenu)
                $conditionnement = null;
                if (! empty($l['conditionnement_id'])) {
                    $conditionnement = Conditionnement::where('produit_id', $produit->id)->find($l['conditionnement_id']);
                    if (! $conditionnement) {
                        throw new CaisseException("Conditionnement introuvable pour « {$produit->nom} ».");
                    }
                    if (floor($quantite) != $quantite) {
                        throw new CaisseException("« {$conditionnement->designation()} » : quantité entière obligatoire.");
                    }
                }
                $facteur = $conditionnement ? (float) $conditionnement->quantite : 1.0;

                $prix = $client->prixPour($produit, $quantite, $conditionnement);
                $convenu = $prixConvenus[$produit->id.'-'.($conditionnement?->id ?? 0)] ?? null;
                if ($convenu !== null && $prixDemande !== null && abs($prixDemande - $convenu) < 0.009) {
                    $prix = $convenu;
                } elseif ($prixDemande !== null && abs($prixDemande - $prix) > 0.009) {
                    if (! $vendeur->estAdmin()) {
                        throw new CaisseException('Seuls l\'administrateur et le gérant peuvent modifier un prix.');
                    }
                    if ($prixDemande < 0) {
                        throw new CaisseException('Prix négatif interdit.');
                    }
                    $prix = $prixDemande;
                }

                $designation = trim((string) ($l['designation'] ?? '')) ?: ($conditionnement?->designation() ?? $produit->nom);

                $lignesPreparees[] = ['produit' => $produit, 'designation' => $designation, 'quantite' => $quantite, 'prix' => $prix, 'total' => round($quantite * $prix), 'conditionnement' => $conditionnement, 'facteur' => $facteur];
            }

            // 2. Totaux et remise
            $sousTotal = array_sum(array_column($lignesPreparees, 'total'));
            if ($remisePourcentage !== null && $remisePourcentage > 0) {
                if (! in_array((float) $remisePourcentage, config('boutique.remises', []), false) && ! $vendeur->estAdmin()) {
                    throw new CaisseException('Remise non prévue : choisissez '.implode(', ', array_map(fn ($p) => $p.' %', config('boutique.remises', []))).'.');
                }
                if ($remisePourcentage > 100) {
                    throw new CaisseException('Remise invalide.');
                }
                $remise = round($sousTotal * $remisePourcentage / 100);
            } else {
                $remisePourcentage = null;
            }
            $remise = round(max(0, $remise));

            if ($remise > $sousTotal) {
                throw new CaisseException('La remise dépasse le montant de la vente.');
            }

            $max = (float) config('boutique.remise_max_caissier', 10);
            if (! $vendeur->estAdmin() && $sousTotal > 0 && $remise / $sousTotal * 100 > $max + 0.001) {
                throw new CaisseException("Remise limitée à {$max} % pour un caissier.");
            }

            $total = $sousTotal - $remise;

            // 3. Paiements : le surplus en espèces devient la monnaie rendue
            $paiements = $this->normaliserPaiements($paiements);
            $this->verifierEspecesEnCaisse($paiements, $session);
            $parAcompte = array_sum(array_map(fn ($p) => $p['mode'] === ModePaiement::Acompte ? $p['montant'] : 0, $paiements));
            if ($parAcompte > $total + 0.009) {
                throw new CaisseException('L\'acompte utilisé dépasse le montant de la vente.');
            }
            $verse = array_sum(array_column($paiements, 'montant'));
            $rendu = 0.0;

            if ($verse > $total) {
                $surplus = $verse - $total;
                $iEspeces = array_search(ModePaiement::Especes, array_column($paiements, 'mode'), true);

                if ($iEspeces === false || $paiements[$iEspeces]['montant'] < $surplus) {
                    throw new CaisseException('Le montant payé dépasse le total. Seules les espèces permettent de rendre la monnaie.');
                }

                $paiements[$iEspeces]['montant'] -= $surplus;
                $rendu = $surplus;
                $paiements = array_values(array_filter($paiements, fn ($p) => $p['montant'] > 0));
                $verse = $total;
            }

            // 4. Crédit : reste à payer. Au bureau, l'admin/gérant peut dépasser le plafond (facture à échéance).
            $reste = $total - $verse;
            if ($reste > 0) {
                if ($client->estComptoir()) {
                    throw new CaisseException('Paiement incomplet : choisissez un client enregistré pour une vente à crédit.');
                }
                if (! $bureau) {
                    $this->verifierCredit($client, $reste);
                }
            }

            // 5. Enregistrement
            $vente = Vente::create([
                'session_caisse_id' => $session?->id,
                'client_id' => $client->id,
                'user_id' => $vendeur->id,
                'depot_id' => $depot->id,
                'sous_total' => $sousTotal,
                'remise' => $remise,
                'remise_pourcentage' => $remise > 0 ? $remisePourcentage : null,
                'total' => $total,
                'montant_paye' => $verse,
                'monnaie_rendue' => $rendu,
                'notes' => $notes,
                'reference_client' => filled($referenceClient) ? trim($referenceClient) : null,
                'date_echeance' => $reste > 0 ? ($echeance ?? now()->addDays((int) config('boutique.echeance_facture', 30))) : null,
            ]);

            foreach ($lignesPreparees as $l) {
                $vente->lignes()->create([
                    'produit_id' => $l['produit']?->id,
                    'conditionnement_id' => $l['conditionnement']?->id,
                    'facteur' => $l['facteur'],
                    'designation' => $l['designation'],
                    'quantite' => $l['quantite'],
                    'prix_unitaire' => $l['prix'],
                    'cout_unitaire' => round((float) ($l['produit']?->prix_achat ?? 0) * $l['facteur'], 2),
                    'total' => $l['total'],
                ]);

                // Sortie de stock (verrou + refus si stock insuffisant) — pas pour les lignes libres
                if ($l['produit'] && $sortirStock) {
                    $this->stock->mouvement(
                        $l['produit'], $depot, TypeMouvement::Vente, $l['quantite'] * $l['facteur'],
                        motif: $bureau ? 'Facture' : 'Vente', source: $vente,
                    );
                }
            }

            foreach ($paiements as $p) {
                if ($p['mode'] === ModePaiement::Acompte) {
                    $this->acomptes->utiliser($client, $p['montant'], $vente->id, $vendeur, $session, $commande);
                }
                $vente->paiements()->create([
                    'session_caisse_id' => $session?->id,
                    'user_id' => $vendeur->id,
                    'mode' => $p['mode'],
                    'montant' => $p['montant'],
                    'reference' => $p['reference'],
                ]);
            }

            $commande?->update(['statut' => StatutCommandeClient::Livree, 'vente_id' => $vente->id]);

            return $vente->fresh(['lignes', 'paiements', 'client']);
        });
    }

    /**
     * Règlement (total ou partiel) d'une vente à crédit.
     * Les espèces passent par une caisse ouverte ; virement, chèque, mobile money peuvent être saisis au bureau.
     */
    public function encaisser(Vente $vente, ?SessionCaisse $session, User $user, ModePaiement $mode, float $montant, ?string $reference = null): Paiement
    {
        if ($session) {
            $this->verifierSessionOuverte($session);
        }
        $this->verifierEspecesEnCaisse([['mode' => $mode]], $session);

        return DB::transaction(function () use ($vente, $session, $user, $mode, $montant, $reference) {
            $vente = Vente::whereKey($vente->id)->lockForUpdate()->firstOrFail();
            $montant = round($montant);

            if ($montant <= 0) {
                throw new CaisseException('Le montant doit être supérieur à zéro.');
            }

            if ($montant > $vente->resteDu()) {
                throw new CaisseException('Le montant dépasse le reste dû ('.number_format($vente->resteDu(), 0, ',', ' ').' KMF).');
            }

            if ($mode === ModePaiement::Acompte) {
                $this->acomptes->utiliser($vente->client, $montant, $vente->id, $user, $session);
            }

            $vente->increment('montant_paye', $montant);

            return $vente->paiements()->create([
                'session_caisse_id' => $session?->id,
                'user_id' => $user->id,
                'mode' => $mode,
                'montant' => $montant,
                'reference' => $reference,
            ]);
        });
    }

    // ------------------------------------------------------------------ retour

    /**
     * @param  array<int, float>  $quantites  [vente_ligne_id => quantité retournée]
     */
    public function retourner(
        Vente $vente,
        ?SessionCaisse $session,
        User $user,
        array $quantites,
        string $motif,
        bool $remettreEnStock = true,
        ModePaiement $modeRemboursement = ModePaiement::Especes,
    ): Retour {
        return DB::transaction(function () use ($vente, $session, $user, $quantites, $motif, $remettreEnStock, $modeRemboursement) {
            $vente = Vente::with('lignes.produit', 'depot', 'client')->whereKey($vente->id)->lockForUpdate()->firstOrFail();

            // Délai d'échange pour les caissiers (48 h par défaut) ; l'admin et le gérant peuvent toujours reprendre
            $delai = (int) config('boutique.delai_retour_heures', 48);
            if ($delai > 0 && ! $user->estAdmin() && $vente->created_at->lt(now()->subHours($delai))) {
                throw new CaisseException("Délai de retour dépassé ({$delai} h après la vente). Demandez au gérant.");
            }

            $quantites = array_filter(array_map('floatval', $quantites), fn ($q) => $q > 0);
            if (empty($quantites)) {
                throw new CaisseException('Aucun article sélectionné pour le retour.');
            }

            // La remise globale est répartie au prorata sur les articles rendus
            $ratio = (float) $vente->sous_total > 0 ? (float) $vente->total / (float) $vente->sous_total : 1;
            $valeur = 0.0;
            $lignesRetour = [];

            foreach ($quantites as $ligneId => $qte) {
                /** @var VenteLigne|null $ligne */
                $ligne = $vente->lignes->firstWhere('id', $ligneId);
                if (! $ligne) {
                    throw new CaisseException('Article introuvable dans cette vente.');
                }
                if ($qte > $ligne->quantiteRetournable() + 0.0001) {
                    throw new CaisseException("« {$ligne->designation} » : au maximum {$ligne->quantiteRetournable()} peut être retourné.");
                }

                $montant = round($qte * (float) $ligne->prix_unitaire * $ratio);
                $valeur += $montant;
                $lignesRetour[] = [$ligne, $qte, $montant];
            }

            // Ce que le client a versé au-delà du nouveau net est remboursé
            $nouveauNet = $vente->netAPayer() - $valeur;
            $aRembourser = max(0, round($vente->payeNet() - $nouveauNet));

            // Remboursement « en avoir » : crédité sur le compte du client, aucun argent ne sort
            $enAvoir = $modeRemboursement === ModePaiement::Acompte;
            if ($aRembourser > 0 && $enAvoir && $vente->client->estComptoir()) {
                throw new CaisseException('Un avoir ne peut être fait qu\'à un client enregistré : remboursez en espèces ou choisissez le client.');
            }

            if ($aRembourser > 0 && ! $enAvoir) {
                if (! $session || ! $session->estOuverte()) {
                    throw new CaisseException('Un remboursement nécessite une caisse ouverte.');
                }
                if ($modeRemboursement === ModePaiement::Especes && $aRembourser > $session->especesAttendues()) {
                    throw new CaisseException('Pas assez d\'espèces dans la caisse pour rembourser.');
                }
            }

            $retour = Retour::create([
                'vente_id' => $vente->id,
                'session_caisse_id' => $session?->id,
                'user_id' => $user->id,
                'total' => $valeur,
                'montant_rembourse' => $aRembourser,
                'mode_remboursement' => $aRembourser > 0 ? $modeRemboursement : null,
                'remis_en_stock' => $remettreEnStock,
                'motif' => $motif,
            ]);

            foreach ($lignesRetour as [$ligne, $qte, $montant]) {
                $retour->lignes()->create(['vente_ligne_id' => $ligne->id, 'quantite' => $qte, 'total' => $montant]);
                $ligne->increment('quantite_retournee', $qte);

                if ($remettreEnStock && $ligne->produit) {
                    $this->stock->mouvement(
                        $ligne->produit, $vente->depot, TypeMouvement::RetourClient, $qte * (float) ($ligne->facteur ?: 1),
                        motif: "Retour {$vente->numero} : {$motif}", source: $retour,
                    );
                }
            }

            $vente->increment('total_retourne', $valeur);
            if ($aRembourser > 0) {
                $vente->increment('montant_rembourse', $aRembourser);
                if ($enAvoir) {
                    $this->acomptes->crediterAvoir($vente->client, $aRembourser, $retour->id, $user, $session);
                }
            }

            return $retour->fresh('lignes');
        });
    }

    // ------------------------------------------------------------------ utilitaires

    private function verifierSessionOuverte(SessionCaisse $session): void
    {
        if (! $session->fresh()?->estOuverte()) {
            throw new CaisseException('La caisse est fermée. Ouvrez une nouvelle session.');
        }
    }

    /** Les espèces doivent toujours entrer dans un tiroir-caisse (session ouverte) pour que la clôture soit juste. */
    private function verifierEspecesEnCaisse(array $paiements, ?SessionCaisse $session): void
    {
        foreach ($paiements as $p) {
            $mode = $p['mode'] instanceof ModePaiement ? $p['mode'] : ModePaiement::tryFrom((string) $p['mode']);
            if ($mode === ModePaiement::Especes && (! $session || ! $session->fresh()?->estOuverte())) {
                throw new CaisseException('Les paiements en espèces doivent être encaissés dans une caisse ouverte.');
            }
        }
    }

    private function verifierCredit(Client $client, float $reste): void
    {
        $plafond = (float) $client->plafond_credit;
        $encours = $client->encoursCredit();

        if ($encours + $reste > $plafond) {
            throw new CaisseException(sprintf(
                'Crédit refusé pour %s : plafond %s KMF, déjà dû %s KMF, demandé %s KMF.',
                $client->nom,
                number_format($plafond, 0, ',', ' '),
                number_format($encours, 0, ',', ' '),
                number_format($reste, 0, ',', ' '),
            ));
        }
    }

    /** @return array<int, array{mode: ModePaiement, montant: float, reference: ?string}> */
    private function normaliserPaiements(array $paiements): array
    {
        $resultat = [];

        foreach ($paiements as $p) {
            $montant = round((float) ($p['montant'] ?? 0));
            if ($montant <= 0) {
                continue;
            }

            $mode = $p['mode'] instanceof ModePaiement ? $p['mode'] : ModePaiement::tryFrom((string) $p['mode']);
            if (! $mode) {
                throw new CaisseException('Mode de paiement inconnu.');
            }

            $resultat[] = ['mode' => $mode, 'montant' => $montant, 'reference' => filled($p['reference'] ?? null) ? trim($p['reference']) : null];
        }

        return $resultat;
    }
}
