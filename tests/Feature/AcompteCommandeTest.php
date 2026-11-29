<?php

namespace Tests\Feature;

use App\Enums\ModePaiement;
use App\Enums\Role;
use App\Enums\StatutCommandeClient;
use App\Enums\TypeClient;
use App\Enums\TypeMouvement;
use App\Models\Client;
use App\Models\CompteTresorerie;
use App\Models\Depot;
use App\Models\ListeScolaire;
use App\Models\Produit;
use App\Models\SessionCaisse;
use App\Models\User;
use App\Services\AcompteService;
use App\Services\CaisseException;
use App\Services\CaisseService;
use App\Services\CommandeClientService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Listes scolaires, commandes clients (réservations, colis de rentrée) et acomptes / avoirs. */
class AcompteCommandeTest extends TestCase
{
    use RefreshDatabase;

    private CaisseService $caisse;

    private AcompteService $acomptes;

    private CommandeClientService $commandes;

    private Depot $depot;

    private User $caissier;

    private User $admin;

    private SessionCaisse $session;

    private Client $parent;

    private Produit $cahier;   // 350 KMF (gros 300 dès 12), 100 en stock

    private Produit $manuel;   // 7 500 KMF, 5 en stock

    protected function setUp(): void
    {
        parent::setUp();
        $this->caisse = app(CaisseService::class);
        $this->acomptes = app(AcompteService::class);
        $this->commandes = app(CommandeClientService::class);
        $this->depot = Depot::create(['nom' => 'Librairie', 'code' => 'MAG', 'principal' => true]);
        $this->caissier = User::factory()->create(['role' => Role::Caissier]);
        $this->admin = User::factory()->create(['role' => Role::Admin]);
        $this->parent = Client::create(['nom' => 'Mme Fatima Said', 'telephone' => '3321010']);

        $this->cahier = Produit::factory()->create(['nom' => 'Cahier 96 p', 'prix_vente' => 350, 'prix_gros' => 300, 'qte_gros' => 12]);
        $this->manuel = Produit::factory()->create(['nom' => 'Maths CM2', 'type' => 'manuel', 'prix_vente' => 7500]);
        app(StockService::class)->mouvement($this->cahier, $this->depot, TypeMouvement::Entree, 100, 220);
        app(StockService::class)->mouvement($this->manuel, $this->depot, TypeMouvement::Entree, 5, 5200);

        $this->session = $this->caisse->ouvrir($this->caissier, $this->depot, 10000);
    }

    public function test_reservation_avec_acompte_puis_livraison_reglee_par_l_acompte(): void
    {
        $commande = $this->commandes->creer($this->parent, [
            ['produit_id' => $this->manuel->id, 'quantite' => 2],
            ['produit_id' => $this->cahier->id, 'quantite' => 4],
        ], $this->caissier, acompte: ['mode' => 'especes', 'montant' => 10000], session: $this->session);

        $this->assertEquals(16400, (float) $commande->total);
        $this->assertEquals(10000, $commande->acompteVerse());
        $this->assertEquals(6400, $commande->resteAPayer());
        $this->assertEquals(10000, $this->parent->soldeAcompte());
        // Le stock ne bouge pas avant la livraison ; l'argent est déjà dans le tiroir
        $this->assertEquals(5, $this->manuel->stockDans($this->depot));
        $this->assertEquals(20000, $this->session->especesAttendues());
        $this->assertEquals(10000, CompteTresorerie::caisse()->solde());

        // Livraison : acompte + complément en MVola
        $vente = $this->caisse->vendre($this->session, $this->caissier, $this->parent, [
            ['produit_id' => $this->manuel->id, 'quantite' => 2, 'prix_unitaire' => 7500],
            ['produit_id' => $this->cahier->id, 'quantite' => 4, 'prix_unitaire' => 350],
        ], [['mode' => 'acompte', 'montant' => 10000], ['mode' => 'mvola', 'montant' => 6400, 'reference' => 'MV9']], commande: $commande);

        $this->assertSame('Payée', $vente->statut);
        $this->assertSame(StatutCommandeClient::Livree, $commande->fresh()->statut);
        $this->assertSame($vente->id, $commande->fresh()->vente_id);
        $this->assertEquals(0, $this->parent->soldeAcompte());
        $this->assertEquals(3, $this->manuel->stockDans($this->depot));
        // L'acompte n'est pas compté deux fois : caisse 10 000 (versement), MVola 6 400
        $this->assertEquals(10000, CompteTresorerie::caisse()->solde());
        $this->assertEquals(6400, CompteTresorerie::pourMode(ModePaiement::Mvola)->solde());
        $this->assertEquals(20000, $this->session->especesAttendues());
    }

    public function test_le_prix_convenu_a_la_reservation_est_tenu(): void
    {
        $commande = $this->commandes->creer($this->parent, [['produit_id' => $this->manuel->id, 'quantite' => 1]], $this->caissier);
        $this->manuel->update(['prix_vente' => 8500]); // nouvel arrivage plus cher

        $vente = $this->caisse->vendre($this->session, $this->caissier, $this->parent,
            [['produit_id' => $this->manuel->id, 'quantite' => 1, 'prix_unitaire' => 7500]],
            [['mode' => 'especes', 'montant' => 7500]], commande: $commande);

        $this->assertEquals(7500, (float) $vente->total);

        // Sans commande, le caissier ne peut pas vendre à l'ancien prix
        $this->expectException(CaisseException::class);
        $this->caisse->vendre($this->session, $this->caissier, $this->parent,
            [['produit_id' => $this->manuel->id, 'quantite' => 1, 'prix_unitaire' => 7500]], [['mode' => 'especes', 'montant' => 7500]]);
    }

    public function test_on_ne_depense_pas_plus_que_l_acompte(): void
    {
        $this->acomptes->verser($this->parent, 5000, ModePaiement::Especes, $this->caissier, $this->session);

        $this->expectException(CaisseException::class);
        $this->caisse->vendre($this->session, $this->caissier, $this->parent,
            [['produit_id' => $this->manuel->id, 'quantite' => 1]], [['mode' => 'acompte', 'montant' => 7500]]);
    }

    public function test_pas_d_acompte_pour_le_client_comptoir(): void
    {
        $this->expectException(CaisseException::class);
        $this->acomptes->verser(Client::comptoir(), 5000, ModePaiement::Especes, $this->caissier, $this->session);
    }

    public function test_retour_rembourse_en_avoir_puis_reutilise(): void
    {
        $vente = $this->caisse->vendre($this->session, $this->caissier, $this->parent,
            [['produit_id' => $this->manuel->id, 'quantite' => 1]], [['mode' => 'especes', 'montant' => 7500]]);

        // Mauvais niveau : le livre est repris, le client garde un avoir (pas d'argent rendu)
        $retour = $this->caisse->retourner($vente, $this->session, $this->caissier, [$vente->lignes->first()->id => 1],
            'Mauvais niveau', modeRemboursement: ModePaiement::Acompte);

        $this->assertEquals(7500, (float) $retour->montant_rembourse);
        $this->assertEquals(7500, $this->parent->soldeAcompte());
        $this->assertEquals(17500, $this->session->especesAttendues()); // rien n'est sorti du tiroir
        $this->assertEquals(7500, CompteTresorerie::caisse()->solde());

        // Il prend des cahiers avec son avoir
        $vente2 = $this->caisse->vendre($this->session, $this->caissier, $this->parent,
            [['produit_id' => $this->cahier->id, 'quantite' => 20]], [['mode' => 'acompte', 'montant' => 6000]]);
        $this->assertEquals(6000, (float) $vente2->total); // 20 × 300 (prix gros dès 12)
        $this->assertEquals(1500, $this->parent->soldeAcompte());
    }

    public function test_commande_annulee_l_acompte_est_rembourse(): void
    {
        $commande = $this->commandes->creer($this->parent, [['produit_id' => $this->manuel->id, 'quantite' => 1]], $this->caissier,
            acompte: ['mode' => 'mvola', 'montant' => 3000, 'reference' => 'MV1'], session: $this->session);
        $this->commandes->annuler($commande);

        $this->assertSame(StatutCommandeClient::Annulee, $commande->fresh()->statut);
        $this->assertEquals(3000, $this->parent->soldeAcompte()); // l'argent reste au client

        $this->acomptes->rembourser($this->parent, 3000, ModePaiement::Especes, $this->caissier, $this->session);
        $this->assertEquals(0, $this->parent->soldeAcompte());
        $this->assertEquals(7000, $this->session->especesAttendues());
        $this->assertEquals(3000, CompteTresorerie::pourMode(ModePaiement::Mvola)->solde());
        $this->assertEquals(-3000, CompteTresorerie::caisse()->solde());
    }

    public function test_colis_de_rentree_depuis_la_liste_scolaire_facture_a_l_ecole(): void
    {
        $ecole = Client::create(['nom' => 'École Fundi Said', 'type' => TypeClient::Ecole]);
        $liste = ListeScolaire::create(['ecole' => 'École Fundi Said', 'niveau' => 'CM2', 'annee_scolaire' => '2026-2027', 'client_id' => $ecole->id]);
        $liste->lignes()->createMany([
            ['produit_id' => $this->manuel->id, 'designation' => 'Maths CM2 (Hachette)', 'quantite' => 1],
            ['produit_id' => $this->cahier->id, 'designation' => 'Cahiers 96 pages', 'quantite' => 6],
            ['produit_id' => null, 'designation' => 'Blouse blanche', 'quantite' => 1],
            ['produit_id' => $this->cahier->id, 'designation' => 'Cahier de brouillon', 'quantite' => 1, 'facultatif' => true],
        ]);

        // Prix de la liste : parent au détail, école au prix gros
        $this->assertEquals(7500 + 6 * 350, $liste->prixPour());
        $this->assertEquals(7500 + 6 * 300, $liste->prixPour($ecole));
        $this->assertCount(1, $liste->manquants($this->depot)); // la blouse n'est pas au catalogue

        // L'école commande 3 colis, paie un acompte par virement, facturée au bureau avec son bon de commande
        $lignes = array_map(fn ($l) => ['produit_id' => $l['produit_id'], 'quantite' => $l['quantite'] * 3], $this->commandes->lignesDepuisListe($liste));
        $commande = $this->commandes->creer($ecole, $lignes, $this->admin, $liste, acompte: ['mode' => 'virement', 'montant' => 10000]);
        $this->assertEquals(3 * 7500 + 18 * 300, (float) $commande->total);

        $vente = $this->commandes->facturer($commande, $this->admin, $this->depot, referenceClient: 'BC 2026/12');

        $this->assertSame('BC 2026/12', $vente->reference_client);
        $this->assertEquals(27900 - 10000, $vente->resteDu());
        $this->assertSame(StatutCommandeClient::Livree, $commande->fresh()->statut);
        $this->assertEquals(2, $this->manuel->stockDans($this->depot));
        $this->assertEquals(0, $ecole->soldeAcompte());
    }

    public function test_annee_scolaire(): void
    {
        $this->travelTo(now()->setDate(2026, 9, 15));
        $this->assertSame('2026-2027', ListeScolaire::anneeEnCours());
        $this->travelTo(now()->setDate(2027, 3, 1));
        $this->assertSame('2026-2027', ListeScolaire::anneeEnCours());
        $this->assertSame('2027-2028', ListeScolaire::anneeSuivante('2026-2027'));
    }
}
