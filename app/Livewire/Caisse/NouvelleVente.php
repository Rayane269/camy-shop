<?php

namespace App\Livewire\Caisse;

use App\Enums\Ile;
use App\Enums\ModePaiement;
use App\Enums\TypeClient;
use App\Models\Client;
use App\Models\CommandeClient;
use App\Models\ListeScolaire;
use App\Models\Produit;
use App\Models\SessionCaisse;
use App\Services\CaisseService;
use App\Services\CommandeClientService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Écran de vente du caissier : scan → panier → paiement(s) → ticket.
 * Les règles (prix, stock, crédit) sont appliquées par CaisseService, côté serveur.
 */
#[Layout('layouts.caisse')]
#[Title('Nouvelle vente')]
class NouvelleVente extends Component
{
    use AvecNotifications;

    // --- Recherche / scan
    public string $recherche = '';

    /** @var array{nom:string, prix:float}|null */
    public ?array $derniereDetection = null;

    // --- Panier : [produit_id => ligne]
    public array $panier = [];

    // --- Client
    public string $modeClient = 'comptoir'; // comptoir | fidele

    public string $rechercheClient = '';

    public ?int $clientId = null;

    public string $nouveauClientNom = '';

    public string $nouveauClientType = 'particulier';

    // --- Totaux et paiement
    /** Remise choisie : 0, 5, 10, 15, 20, 25 ou 30 % (config boutique.remises). */
    public $remise = 0;

    public array $paiements = [];

    public string $notes = '';

    /** Dernière vente validée (écran « merci » + réimpression). */
    public ?array $derniereVente = null;

    // --- Liste scolaire
    public bool $panneauListe = false;

    public string $rechercheListe = '';

    // --- Livraison d'une commande client (réservation, colis de rentrée) : /vente?commande=12
    #[Url(as: 'commande')]
    public ?int $commandeId = null;

    // --- Enregistrer le panier comme commande (au lieu d'une vente)
    public bool $panneauCommande = false;

    public ?string $datePrevue = null;

    public function mount()
    {
        if (! $this->session) {
            session()->flash('erreur', 'Ouvrez d\'abord votre caisse.');

            return $this->redirectRoute('caisse.accueil', navigate: true);
        }

        $commande = $this->commandeId;
        $this->reinitialiser();
        if ($commande) {
            $this->chargerCommande($commande);
        }
    }

    #[Computed]
    public function session(): ?SessionCaisse
    {
        return SessionCaisse::ouvertePour(auth()->user());
    }

    // ================================================================ scan et recherche

    #[Computed]
    public function resultats(): Collection
    {
        $terme = trim($this->recherche);
        if (mb_strlen($terme) < 2) {
            return collect();
        }

        return Produit::query()
            ->where('actif', true)
            ->recherche($terme)
            ->with(['stocks' => fn ($q) => $q->where('depot_id', $this->session?->depot_id), 'conditionnements'])
            ->orderBy('nom')
            ->limit(8)
            ->get();
    }

    /**
     * Appelé par la douchette (code passé en paramètre) ou par Entrée dans le champ de recherche.
     * Le code peut être celui de l'article, d'un paquet / carton, un ISBN ou une référence interne.
     */
    public function scanner(?string $code = null): void
    {
        $terme = trim($code ?? $this->recherche);
        if ($terme === '') {
            return;
        }

        [$produit, $conditionnement] = Produit::parCode($terme);
        if ($produit && ! $produit->actif) {
            $produit = null;
        }

        if (! $produit && $code === null && $this->resultats->count() === 1) {
            $produit = $this->resultats->first();
        }

        if ($produit) {
            $this->ajouter($produit->id, $conditionnement?->id);

            return;
        }

        if ($code !== null || $this->resultats->isEmpty()) {
            $this->dispatch('bip', type: 'erreur');
            $this->erreur("Aucun article pour « {$terme} ».", 'Code inconnu');
            $this->recherche = '';
        }
    }

    public static function cle(int $produitId, ?int $conditionnementId = null): string
    {
        return 'p'.$produitId.($conditionnementId ? 'c'.$conditionnementId : '');
    }

    public function ajouter(int $produitId, ?int $conditionnementId = null, float $quantite = 1, bool $bip = true): void
    {
        $produit = Produit::find($produitId);
        if (! $produit || ! $produit->actif || $quantite <= 0) {
            return;
        }

        $conditionnement = $conditionnementId ? $produit->conditionnements()->find($conditionnementId) : null;
        $cle = self::cle($produit->id, $conditionnement?->id);

        if (isset($this->panier[$cle])) {
            $this->panier[$cle]['quantite'] = (float) $this->panier[$cle]['quantite'] + $quantite;
            $this->ajusterPrix($cle);
        } else {
            $prix = $this->client()->prixPour($produit, $quantite, $conditionnement);
            $this->panier[$cle] = [
                'produit_id' => $produit->id,
                'conditionnement_id' => $conditionnement?->id,
                'facteur' => $conditionnement ? (float) $conditionnement->quantite : 1.0,
                'reference' => $produit->reference,
                'nom' => $conditionnement?->designation() ?? $produit->nom,
                'sous_titre' => $produit->sous_titre,
                'unite' => $conditionnement?->nom ?? $produit->unite->label(),
                'decimale' => ! $conditionnement && $produit->unite->decimale(),
                'prix' => $prix,
                'prix_base' => $prix,
                'prix_detail' => $conditionnement ? (float) $conditionnement->prix_vente : (float) $produit->prix_vente,
                'quantite' => $quantite,
                'stock' => $produit->stockDans($this->session->depot_id),
            ];
        }

        $ligne = $this->panier[$cle];
        $this->derniereDetection = ['nom' => $ligne['nom'], 'prix' => $ligne['prix']];
        $this->derniereVente = null;
        $this->recherche = '';
        unset($this->resultats);
        if ($bip) {
            $this->dispatch('bip', type: 'ok');
        }
    }

    public function changerQuantite(string $cle, int $delta): void
    {
        if (! isset($this->panier[$cle])) {
            return;
        }

        $q = (float) $this->panier[$cle]['quantite'] + $delta;
        if ($q <= 0) {
            $this->retirer($cle);
        } else {
            $this->panier[$cle]['quantite'] = $q;
            $this->ajusterPrix($cle);
        }
    }

    public function retirer(string $cle): void
    {
        unset($this->panier[$cle]);
    }

    /**
     * Une saisie différée peut arriver après qu'une ligne a été retirée ou la vente validée :
     * Livewire recréerait une ligne incomplète. On ignore ces lignes fantômes.
     */
    public function updatedPanier(): void
    {
        $this->panier = array_filter($this->panier, fn ($l) => is_array($l) && isset($l['produit_id'], $l['nom']));

        foreach ($this->panier as $cle => $l) {
            $q = max(0, (float) ($l['quantite'] ?: 0));
            $this->panier[$cle]['quantite'] = $l['decimale'] ? round($q, 3) : floor($q);
            $this->panier[$cle]['prix'] = max(0, (float) ($l['prix'] ?: 0));
            $this->ajusterPrix($cle);
        }
    }

    /**
     * Recalcule le prix de la ligne (le prix gros peut s'appliquer à partir d'une quantité).
     * Un prix modifié à la main par l'admin ou le gérant est conservé.
     */
    private function ajusterPrix(string $cle, ?Client $client = null): void
    {
        $l = $this->panier[$cle] ?? null;
        $produit = $l ? Produit::find($l['produit_id']) : null;
        if (! $produit || ! empty($l['convenu'])) {
            return;
        }

        $conditionnement = $l['conditionnement_id'] ? $produit->conditionnements()->find($l['conditionnement_id']) : null;
        $base = ($client ?? $this->client())->prixPour($produit, (float) $l['quantite'], $conditionnement);

        if (abs((float) $l['prix'] - (float) $l['prix_base']) < 0.009) {
            $this->panier[$cle]['prix'] = $base;
        }
        $this->panier[$cle]['prix_base'] = $base;
    }

    // ================================================================ listes scolaires

    #[Computed]
    public function listesTrouvees(): Collection
    {
        $terme = trim($this->rechercheListe);

        return ListeScolaire::actives()
            ->withCount('lignes')
            ->when($terme !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('ecole', "%{$terme}%")->orWhereLike('niveau', "%{$terme}%")))
            ->orderByRaw('CASE WHEN annee_scolaire = ? THEN 0 ELSE 1 END', [ListeScolaire::anneeEnCours()])
            ->orderByDesc('annee_scolaire')->orderBy('ecole')->orderBy('niveau')
            ->limit(12)
            ->get();
    }

    /** Le parent apporte la liste de l'école : tout passe au panier d'un clic. */
    public function chargerListe(int $id, bool $avecFacultatifs = false): void
    {
        $liste = ListeScolaire::with('lignes.produit')->find($id);
        if (! $liste) {
            return;
        }

        $absents = [];
        foreach ($liste->lignes as $l) {
            if ($l->facultatif && ! $avecFacultatifs) {
                continue;
            }
            if (! $l->produit || ! $l->produit->actif) {
                $absents[] = $l->designation;

                continue;
            }
            $this->ajouter($l->produit_id, null, (float) $l->quantite, bip: false);
        }

        $this->panneauListe = false;
        $this->rechercheListe = '';
        $this->dispatch('bip', type: 'ok');
        $this->succes(
            $absents ? 'À voir avec le client (pas au catalogue) : '.implode(', ', $absents) : 'Vérifiez les quantités et le stock de chaque ligne.',
            "Liste {$liste->niveau} — {$liste->ecole} ajoutée",
        );
    }

    // ================================================================ commandes clients et acomptes

    #[Computed]
    public function commande(): ?CommandeClient
    {
        return $this->commandeId ? CommandeClient::with('lignes', 'client')->find($this->commandeId) : null;
    }

    /** Livraison : les articles de la commande passent au panier, au prix convenu, et l'acompte est proposé. */
    public function chargerCommande(int $id): void
    {
        $commande = CommandeClient::with('lignes', 'client')->find($id);
        if (! $commande || ! $commande->statut->ouverte()) {
            $this->erreur('Cette commande n\'est plus à livrer.');
            $this->commandeId = null;

            return;
        }

        $this->commandeId = $commande->id;
        $this->modeClient = 'fidele';
        $this->clientId = $commande->client_id;
        $this->panier = [];
        foreach ($commande->lignes as $l) {
            $this->ajouter($l->produit_id, $l->conditionnement_id, (float) $l->quantite, bip: false);
            $cle = self::cle($l->produit_id, $l->conditionnement_id);
            if (isset($this->panier[$cle])) {
                $this->panier[$cle]['prix'] = (float) $l->prix_unitaire;
                $this->panier[$cle]['prix_base'] = (float) $l->prix_unitaire;
                $this->panier[$cle]['convenu'] = true; // prix de la réservation, tenu à la livraison
            }
        }
        unset($this->commande);
        $this->utiliserAcompte();
    }

    public function oublierCommande(): void
    {
        $this->reinitialiser();
    }

    #[Computed]
    public function soldeAcompte(): float
    {
        return $this->clientId ? max(0, $this->client()->soldeAcompte()) : 0.0;
    }

    /** Règle la vente avec l'acompte / l'avoir du client (dans la limite de son solde). */
    public function utiliserAcompte(): void
    {
        unset($this->soldeAcompte);
        $solde = $this->soldeAcompte;
        if ($solde <= 0) {
            return;
        }

        $this->paiements = array_values(array_filter($this->paiements, fn ($p) => $p['mode'] !== ModePaiement::Acompte->value && (float) ($p['montant'] ?: 0) > 0));
        $montant = min($solde, $this->total);
        array_unshift($this->paiements, ['mode' => ModePaiement::Acompte->value, 'montant' => $montant, 'reference' => null]);
        if ($this->total - $montant > 0) {
            $this->paiements[] = ['mode' => ModePaiement::Especes->value, 'montant' => null, 'reference' => null];
        }
    }

    /**
     * Le panier devient une commande (manuels à recevoir, colis à préparer) : rien ne sort du stock,
     * l'argent versé maintenant est un acompte.
     */
    public function enregistrerCommande(CommandeClientService $service): void
    {
        if (empty($this->panier)) {
            $this->erreur('Le panier est vide.');

            return;
        }
        if (! $this->clientId) {
            $this->erreur('Choisissez ou créez le client (nom et téléphone) pour le prévenir quand ce sera prêt.', 'Client obligatoire');

            return;
        }

        $versements = array_values(array_filter($this->paiements, fn ($p) => (float) ($p['montant'] ?: 0) > 0 && $p['mode'] !== ModePaiement::Acompte->value));
        if (count($versements) > 1) {
            $this->erreur('Un seul moyen de paiement pour l\'acompte (ajoutez les autres ensuite depuis « Commandes »).');

            return;
        }

        $commande = $this->executer(fn () => $service->creer(
            $this->client(),
            array_values(array_map(fn ($l) => [
                'produit_id' => $l['produit_id'],
                'conditionnement_id' => $l['conditionnement_id'] ?? null,
                'quantite' => (float) $l['quantite'],
                'prix_unitaire' => (float) $l['prix'],
            ], $this->panier)),
            auth()->user(),
            datePrevue: $this->datePrevue ? Carbon::parse($this->datePrevue) : null,
            notes: $this->notes ?: null,
            acompte: $versements ? ['mode' => $versements[0]['mode'], 'montant' => (float) $versements[0]['montant'], 'reference' => $versements[0]['reference'] ?? null] : null,
            session: $this->session,
        ));

        if (! $commande) {
            return;
        }

        $this->succes('Acompte : '.number_format($commande->acompteVerse(), 0, ',', ' ').' KMF — reste à la livraison : '.number_format($commande->resteAPayer(), 0, ',', ' ').' KMF',
            "Commande {$commande->numero} enregistrée");
        if ($acompte = $commande->acomptes()->latest('id')->first()) {
            $this->imprimerAcompte($acompte, ouvrirTiroir: $acompte->mode === ModePaiement::Especes);
        }
        $this->reinitialiser();
    }

    // ================================================================ client

    public function client(): Client
    {
        return ($this->clientId ? Client::find($this->clientId) : null) ?? Client::comptoir();
    }

    public function choisirModeClient(string $mode): void
    {
        if ($this->commandeId) {
            return; // livraison de commande : le client est celui de la commande
        }
        $this->modeClient = $mode === 'fidele' ? 'fidele' : 'comptoir';
        if ($this->modeClient === 'comptoir') {
            $this->clientId = null;
            $this->rechercheClient = '';
            $this->recalculerPrix();
        }
    }

    #[Computed]
    public function clientsTrouves(): Collection
    {
        $terme = trim($this->rechercheClient);
        if (mb_strlen($terme) < 2 || $this->clientId) {
            return collect();
        }

        $chiffres = preg_replace('/\D/', '', $terme);

        return Client::query()
            ->where('nom', '!=', Client::COMPTOIR)
            ->where(function ($q) use ($terme, $chiffres) {
                $q->whereLike('nom', "%{$terme}%");
                if (strlen($chiffres) >= 3) {
                    $q->orWhereLike('telephone', "%{$chiffres}%");
                }
            })
            ->limit(5)
            ->get();
    }

    public function choisirClient(int $id): void
    {
        $this->clientId = $id;
        unset($this->soldeAcompte);
        $this->rechercheClient = '';
        $this->recalculerPrix();
    }

    public function oublierClient(): void
    {
        if ($this->commandeId) {
            $this->erreur('Livraison de commande : le client ne peut pas changer.');

            return;
        }
        $this->clientId = null;
        $this->paiements = array_values(array_filter($this->paiements, fn ($p) => $p['mode'] !== ModePaiement::Acompte->value)) ?: [['mode' => ModePaiement::Especes->value, 'montant' => null, 'reference' => null]];
        $this->recalculerPrix();
    }

    /** Création rapide : nom + téléphone tapé dans la recherche. */
    public function creerClient(): void
    {
        $telephone = preg_match('/\d{5,}/', preg_replace('/\s/', '', $this->rechercheClient)) ? trim($this->rechercheClient) : null;

        $this->validate([
            'nouveauClientNom' => 'required|string|max:255',
        ], [], ['nouveauClientNom' => 'nom du client']);

        if ($telephone && Client::where('telephone', $telephone)->exists()) {
            $this->erreur('Un client existe déjà avec ce téléphone.');

            return;
        }

        $client = Client::create([
            'nom' => trim($this->nouveauClientNom),
            'telephone' => $telephone,
            'type' => TypeClient::from($this->nouveauClientType),
            'ile' => Ile::Ngazidja,
        ]);

        $this->nouveauClientNom = '';
        $this->choisirClient($client->id);
        $this->succes("Client « {$client->nom} » créé.");
    }

    private function recalculerPrix(): void
    {
        $client = $this->client();
        foreach (array_keys($this->panier) as $cle) {
            $this->ajusterPrix($cle, $client);
        }
    }

    // ================================================================ totaux et paiements

    /** Les totaux sont recalculés à chaque affichage (le panier ou les paiements ont pu changer pendant la requête). */
    public function rendering(): void
    {
        unset($this->sousTotal, $this->total, $this->verse);
    }

    #[Computed]
    public function sousTotal(): float
    {
        return array_sum(array_map(fn ($l) => round((float) $l['quantite'] * (float) $l['prix']), $this->panier));
    }

    #[Computed]
    public function total(): float
    {
        return max(0, $this->sousTotal - $this->montantRemise());
    }

    /** Montant de la remise en KMF (pourcentage choisi appliqué au sous-total). */
    public function montantRemise(): float
    {
        return round($this->sousTotal * (float) ($this->remise ?: 0) / 100);
    }

    /** Pourcentages proposés ; au-delà de son plafond, un caissier ne peut pas les choisir. */
    public function remisesProposees(): array
    {
        $max = auth()->user()?->estAdmin() ? 100 : (float) config('boutique.remise_max_caissier', 30);

        return array_map(fn ($p) => ['pct' => $p, 'permis' => $p <= $max + 0.001], config('boutique.remises', []));
    }

    public function choisirRemise($pct): void
    {
        $pct = (float) $pct;
        $permis = collect($this->remisesProposees())->firstWhere('pct', $pct);
        $this->remise = $pct > 0 && $permis && $permis['permis'] ? $pct : 0;
    }

    #[Computed]
    public function verse(): float
    {
        return array_sum(array_map(fn ($p) => (float) ($p['montant'] ?: 0), $this->paiements));
    }

    public function updatedPaiements(): void
    {
        $this->paiements = array_values(array_filter($this->paiements, fn ($p) => is_array($p) && isset($p['mode'])));
        if (empty($this->paiements)) {
            $this->paiements = [['mode' => ModePaiement::Especes->value, 'montant' => null, 'reference' => null]];
        }
    }

    public function ajouterPaiement(string $mode = 'mvola'): void
    {
        $this->paiements[] = ['mode' => $mode, 'montant' => max(0, $this->total - $this->verse) ?: null, 'reference' => null];
    }

    public function retirerPaiement(int $i): void
    {
        unset($this->paiements[$i]);
        $this->updatedPaiements();
    }

    public function montantExact(): void
    {
        $i = array_key_last($this->paiements);
        $autres = $this->verse - (float) ($this->paiements[$i]['montant'] ?: 0);
        $this->paiements[$i]['montant'] = max(0, $this->total - $autres);
    }

    public function ajouterBillet(int $montant): void
    {
        foreach ($this->paiements as $i => $p) {
            if ($p['mode'] === ModePaiement::Especes->value) {
                $this->paiements[$i]['montant'] = (float) ($p['montant'] ?: 0) + $montant;

                return;
            }
        }
        $this->paiements[] = ['mode' => ModePaiement::Especes->value, 'montant' => $montant, 'reference' => null];
    }

    // ================================================================ validation

    public function valider(CaisseService $caisse): void
    {
        if (empty($this->panier)) {
            $this->erreur('Le panier est vide.');

            return;
        }

        $vente = $this->executer(fn () => $caisse->vendre(
            $this->session,
            auth()->user(),
            $this->client(),
            array_values(array_map(fn ($l) => [
                'produit_id' => $l['produit_id'],
                'conditionnement_id' => $l['conditionnement_id'] ?? null,
                'quantite' => (float) $l['quantite'],
                'prix_unitaire' => (float) $l['prix'],
            ], $this->panier)),
            $this->paiements,
            0,
            $this->notes ?: null,
            $this->commande,
            remisePourcentage: (float) ($this->remise ?: 0),
        ));

        if (! $vente) {
            return;
        }

        $this->reinitialiser();
        $this->derniereVente = [
            'id' => $vente->id,
            'numero' => $vente->numero,
            'total' => (float) $vente->total,
            'rendu' => (float) $vente->monnaie_rendue,
            'reste' => $vente->resteDu(),
        ];

        $message = 'Total '.number_format((float) $vente->total, 0, ',', ' ').' KMF';
        if ((float) $vente->monnaie_rendue > 0) {
            $message .= ' — Monnaie à rendre : '.number_format((float) $vente->monnaie_rendue, 0, ',', ' ').' KMF';
        }
        $this->succes($message, "Vente {$vente->numero} enregistrée");
        // Tiroir-caisse : s'ouvre quand des espèces entrent
        $this->imprimerVente($vente, ouvrirTiroir: $vente->paiements->contains(fn ($p) => $p->mode === ModePaiement::Especes));
    }

    public function reimprimer(): void
    {
        if ($this->derniereVente) {
            $this->imprimerVente($this->derniereVente['id']);
        }
    }

    public function reinitialiser(): void
    {
        $this->panier = [];
        $this->commandeId = null;
        $this->panneauCommande = false;
        $this->panneauListe = false;
        $this->datePrevue = null;
        unset($this->commande, $this->soldeAcompte);
        $this->recherche = '';
        $this->modeClient = 'comptoir';
        $this->clientId = null;
        $this->rechercheClient = '';
        $this->remise = 0;
        $this->notes = '';
        $this->derniereDetection = null;
        $this->paiements = [['mode' => ModePaiement::Especes->value, 'montant' => null, 'reference' => null]];
        unset($this->resultats);
    }

    /** État envoyé à l'affichage client (2e écran). */
    public function etatAffichage(): array
    {
        if ($this->derniereVente && empty($this->panier)) {
            return ['statut' => 'merci'] + $this->derniereVente;
        }

        if (empty($this->panier)) {
            return ['statut' => 'accueil'];
        }

        return [
            'statut' => 'vente',
            'client' => $this->clientId ? $this->client()->nom : null,
            'lignes' => array_values(array_map(fn ($l) => [
                'nom' => $l['nom'],
                'quantite' => (float) $l['quantite'],
                'unite' => $l['unite'],
                'prix' => (float) $l['prix'],
                'total' => round((float) $l['quantite'] * (float) $l['prix']),
            ], $this->panier)),
            'sous_total' => $this->sousTotal,
            'remise' => $this->montantRemise(),
            'total' => $this->total,
            'verse' => $this->verse,
            'rendu' => max(0, $this->verse - $this->total),
            'derniere' => $this->derniereDetection['nom'] ?? null,
        ];
    }

    public function render()
    {
        return view('livewire.caisse.nouvelle-vente', [
            'modes' => ModePaiement::options(),
        ]);
    }
}
