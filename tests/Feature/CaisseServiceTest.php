<?php

namespace Tests\Feature;

use App\Enums\ModePaiement;
use App\Enums\Role;
use App\Enums\TypeClient;
use App\Enums\TypeMouvement;
use App\Models\Client;
use App\Models\Depot;
use App\Models\Produit;
use App\Models\SessionCaisse;
use App\Models\User;
use App\Services\CaisseException;
use App\Services\CaisseService;
use App\Services\StockInsuffisantException;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CaisseServiceTest extends TestCase
{
    use RefreshDatabase;

    private CaisseService $caisse;

    private Depot $depot;

    private User $caissier;

    private User $admin;

    private SessionCaisse $session;

    private Produit $panneau;   // 75 000 KMF, 10 en stock

    private Produit $cable;     // 1 000 KMF / m, 100 m en stock

    protected function setUp(): void
    {
        parent::setUp();
        $this->caisse = app(CaisseService::class);
        $this->depot = Depot::create(['nom' => 'Magasin', 'code' => 'MAG', 'principal' => true]);
        $this->caissier = User::factory()->create(['role' => Role::Caissier]);
        $this->admin = User::factory()->create(['role' => Role::Admin]);

        $this->panneau = Produit::factory()->create(['prix_vente' => 75000, 'prix_gros' => 70000]);
        $this->cable = Produit::factory()->auMetre()->create(['prix_vente' => 1000]);
        app(StockService::class)->mouvement($this->panneau, $this->depot, TypeMouvement::Entree, 10, 55000);
        app(StockService::class)->mouvement($this->cable, $this->depot, TypeMouvement::Entree, 100, 600);

        $this->session = $this->caisse->ouvrir($this->caissier, $this->depot, 20000);
    }

    private function vendre(array $lignes, array $paiements, ?Client $client = null, float $remise = 0, ?User $vendeur = null)
    {
        return $this->caisse->vendre($this->session, $vendeur ?? $this->caissier, $client ?? Client::comptoir(), $lignes, $paiements, $remise);
    }

    public function test_vente_simple_en_especes_avec_monnaie_rendue(): void
    {
        $vente = $this->vendre(
            [['produit_id' => $this->panneau->id, 'quantite' => 2], ['produit_id' => $this->cable->id, 'quantite' => 12.5]],
            [['mode' => 'especes', 'montant' => 200000]],
        );

        $this->assertEquals(162500, (float) $vente->total);         // 2 × 75 000 + 12,5 × 1 000
        $this->assertEquals(162500, (float) $vente->montant_paye);
        $this->assertEquals(37500, (float) $vente->monnaie_rendue);
        $this->assertEquals(0, $vente->resteDu());
        $this->assertSame('Payée', $vente->statut);
        $this->assertMatchesRegularExpression('/^V\d{2}-\d{6}$/', $vente->numero);
        $this->assertSame(8.0, $this->panneau->stockDans($this->depot));
        $this->assertSame(87.5, $this->cable->stockDans($this->depot));
        $this->assertEquals(55000, (float) $vente->lignes->first()->cout_unitaire);
    }

    public function test_paiement_mixte_especes_et_mobile_money(): void
    {
        $vente = $this->vendre(
            [['produit_id' => $this->panneau->id, 'quantite' => 1]],
            [['mode' => 'mvola', 'montant' => 50000, 'reference' => 'MV123'], ['mode' => 'especes', 'montant' => 30000]],
        );

        $this->assertCount(2, $vente->paiements);
        $this->assertEquals(25000, (float) $vente->paiements->firstWhere('mode', ModePaiement::Especes)->montant);
        $this->assertEquals(5000, (float) $vente->monnaie_rendue);
        $this->assertEquals(20000 + 25000, $this->session->especesAttendues());
    }

    public function test_on_ne_rend_pas_la_monnaie_sur_du_mobile_money(): void
    {
        $this->expectException(CaisseException::class);
        $this->vendre([['produit_id' => $this->panneau->id, 'quantite' => 1]], [['mode' => 'huri_money', 'montant' => 80000]]);
    }

    public function test_prix_gros_pour_les_ecoles_et_revendeurs(): void
    {
        $ecole = Client::create(['nom' => 'École Fundi Said', 'type' => TypeClient::Ecole]);
        $vente = $this->vendre([['produit_id' => $this->panneau->id, 'quantite' => 1]], [['mode' => 'especes', 'montant' => 70000]], $ecole);
        $this->assertEquals(70000, (float) $vente->total);

        // Une administration paie le prix détail (pas de prix gros automatique)
        $admin = Client::create(['nom' => 'Mairie de Moroni', 'type' => TypeClient::Administration]);
        $this->assertEquals(75000, $admin->prixPour($this->panneau));
        $this->assertEquals(70000, Client::create(['nom' => 'Al-Kamar', 'type' => TypeClient::Revendeur])->prixPour($this->panneau));
    }

    public function test_prix_gros_pour_tous_a_partir_d_une_quantite(): void
    {
        $this->panneau->update(['qte_gros' => 3]);

        $petit = $this->vendre([['produit_id' => $this->panneau->id, 'quantite' => 2]], [['mode' => 'especes', 'montant' => 150000]]);
        $this->assertEquals(150000, (float) $petit->total);

        $gros = $this->vendre([['produit_id' => $this->panneau->id, 'quantite' => 3]], [['mode' => 'especes', 'montant' => 210000]]);
        $this->assertEquals(210000, (float) $gros->total);
    }

    public function test_un_paquet_sort_toutes_ses_unites_du_stock_et_revient_au_retour(): void
    {
        $cahier = Produit::factory()->create(['prix_vente' => 350]);
        app(StockService::class)->mouvement($cahier, $this->depot, TypeMouvement::Entree, 100, 220);
        $paquet = $cahier->conditionnements()->create(['nom' => 'Paquet de 10', 'quantite' => 10, 'code_barre' => 'PQ10', 'prix_vente' => 3200, 'prix_gros' => 2900]);

        // Le code-barre du paquet est reconnu
        [$p, $c] = Produit::parCode('PQ10');
        $this->assertTrue($p->is($cahier));
        $this->assertTrue($c->is($paquet));

        $vente = $this->vendre([['produit_id' => $cahier->id, 'conditionnement_id' => $paquet->id, 'quantite' => 2]], [['mode' => 'especes', 'montant' => 6400]]);
        $this->assertEquals(6400, (float) $vente->total);
        $this->assertSame('Paquet de 10', $vente->lignes->first()->conditionnement->nom);
        $this->assertEquals(80, $cahier->stockDans($this->depot));
        $this->assertEquals(2200, (float) $vente->lignes->first()->cout_unitaire); // 10 × 220

        // Retour d'un paquet : 10 cahiers reviennent en stock
        $this->caisse->retourner($vente, $this->session, $this->caissier, [$vente->lignes->first()->id => 1], 'Doublon');
        $this->assertEquals(90, $cahier->stockDans($this->depot));

        // Prix gros du paquet pour une école
        $ecole = Client::create(['nom' => 'École', 'type' => TypeClient::Ecole]);
        $this->assertEquals(2900, $ecole->prixPour($cahier, 1, $paquet));
    }

    public function test_retour_refuse_au_caissier_apres_48_heures(): void
    {
        $vente = $this->vendre([['produit_id' => $this->panneau->id, 'quantite' => 1]], [['mode' => 'especes', 'montant' => 75000]]);
        $this->travel(49)->hours();

        try {
            $this->caisse->retourner($vente, $this->session, $this->caissier, [$vente->lignes->first()->id => 1], 'Erreur');
            $this->fail('Le retour aurait dû être refusé');
        } catch (CaisseException $e) {
            $this->assertStringContainsString('Délai de retour dépassé', $e->getMessage());
        }

        // Le gérant / l'admin peut encore reprendre l'article
        $session = $this->caisse->ouvrir($this->admin, $this->depot, 100000);
        $retour = $this->caisse->retourner($vente, $session, $this->admin, [$vente->lignes->first()->id => 1], 'Geste commercial');
        $this->assertEquals(75000, (float) $retour->montant_rembourse);
    }

    public function test_un_livre_se_retrouve_par_son_isbn_meme_avec_tirets(): void
    {
        $livre = Produit::factory()->create(['nom' => 'Mathématiques CM2', 'type' => 'manuel', 'isbn' => '9782011174451', 'auteur' => 'J.-P. Blanc']);

        $this->assertTrue(Produit::parCode('978-2-01-117445-1')[0]->is($livre));
        $this->assertTrue(Produit::recherche('Blanc')->first()->is($livre));
    }

    public function test_un_caissier_ne_peut_pas_changer_un_prix(): void
    {
        $this->expectException(CaisseException::class);
        $this->vendre([['produit_id' => $this->panneau->id, 'quantite' => 1, 'prix_unitaire' => 50000]], [['mode' => 'especes', 'montant' => 50000]]);
    }

    public function test_un_admin_peut_changer_un_prix(): void
    {
        $session = $this->caisse->ouvrir($this->admin, $this->depot, 0);
        $vente = $this->caisse->vendre($session, $this->admin, Client::comptoir(),
            [['produit_id' => $this->panneau->id, 'quantite' => 1, 'prix_unitaire' => 60000]], [['mode' => 'especes', 'montant' => 60000]]);

        $this->assertEquals(60000, (float) $vente->total);
    }

    public function test_remise_limitee_pour_un_caissier(): void
    {
        config(['boutique.remise_max_caissier' => 10]);
        $vente = $this->vendre([['produit_id' => $this->panneau->id, 'quantite' => 1]], [['mode' => 'especes', 'montant' => 67500]], remise: 7500);
        $this->assertEquals(67500, (float) $vente->total);

        $this->expectException(CaisseException::class);
        $this->vendre([['produit_id' => $this->panneau->id, 'quantite' => 1]], [['mode' => 'especes', 'montant' => 60000]], remise: 15000);
    }

    public function test_remise_en_pourcentage_choisie_a_la_caisse(): void
    {
        // 2 × 75 000 = 150 000, remise 10 % → 135 000
        $vente = $this->caisse->vendre($this->session, $this->caissier, Client::comptoir(),
            [['produit_id' => $this->panneau->id, 'quantite' => 2]], [['mode' => 'especes', 'montant' => 135000]], remisePourcentage: 10);
        $this->assertEquals(15000, (float) $vente->remise);
        $this->assertEquals(10, (float) $vente->remise_pourcentage);
        $this->assertEquals(135000, (float) $vente->total);

        // 30 % : autorisé par défaut au caissier
        $vente = $this->caisse->vendre($this->session, $this->caissier, Client::comptoir(),
            [['produit_id' => $this->panneau->id, 'quantite' => 1]], [['mode' => 'especes', 'montant' => 52500]], remisePourcentage: 30);
        $this->assertEquals(52500, (float) $vente->total);

        // Un pourcentage hors de la liste est refusé au caissier
        try {
            $this->caisse->vendre($this->session, $this->caissier, Client::comptoir(),
                [['produit_id' => $this->panneau->id, 'quantite' => 1]], [['mode' => 'especes', 'montant' => 69000]], remisePourcentage: 8);
            $this->fail('Remise de 8 % aurait dû être refusée');
        } catch (CaisseException $e) {
            $this->assertStringContainsString('Remise non prévue', $e->getMessage());
        }

        // Plafond du caissier abaissé à 10 % : 20 % refusé
        config(['boutique.remise_max_caissier' => 10]);
        $this->expectException(CaisseException::class);
        $this->caisse->vendre($this->session, $this->caissier, Client::comptoir(),
            [['produit_id' => $this->panneau->id, 'quantite' => 1]], [['mode' => 'especes', 'montant' => 60000]], remisePourcentage: 20);
    }

    public function test_credit_refuse_au_client_comptoir(): void
    {
        $this->expectException(CaisseException::class);
        $this->vendre([['produit_id' => $this->panneau->id, 'quantite' => 1]], [['mode' => 'especes', 'montant' => 10000]]);
    }

    public function test_credit_dans_la_limite_du_plafond_puis_reglement(): void
    {
        $client = Client::create(['nom' => 'Lycée de Moroni', 'type' => TypeClient::Ecole, 'plafond_credit' => 100000]);
        $this->panneau->update(['prix_gros' => null]);

        $vente = $this->vendre([['produit_id' => $this->panneau->id, 'quantite' => 1]], [['mode' => 'especes', 'montant' => 25000]], $client);
        $this->assertEquals(50000, $vente->resteDu());
        $this->assertSame('Partielle', $vente->statut);
        $this->assertEquals(50000, $client->encoursCredit());

        // Le plafond (100 000) serait dépassé : 50 000 + 75 000
        try {
            $this->vendre([['produit_id' => $this->panneau->id, 'quantite' => 1]], [], $client);
            $this->fail('Le crédit aurait dû être refusé');
        } catch (CaisseException) {
        }

        $this->caisse->encaisser($vente, $this->session, $this->caissier, ModePaiement::Mvola, 50000, 'MV999');
        $this->assertEquals(0, $vente->fresh()->resteDu());
        $this->assertEquals(0, $client->encoursCredit());
    }

    public function test_vente_refusee_si_stock_insuffisant_sans_rien_enregistrer(): void
    {
        try {
            $this->vendre([['produit_id' => $this->panneau->id, 'quantite' => 11]], [['mode' => 'especes', 'montant' => 825000]]);
            $this->fail('La vente aurait dû être refusée');
        } catch (StockInsuffisantException) {
        }

        $this->assertDatabaseCount('ventes', 0);
        $this->assertDatabaseCount('paiements', 0);
        $this->assertSame(10.0, $this->panneau->stockDans($this->depot));
    }

    public function test_retour_partiel_rembourse_et_remet_en_stock(): void
    {
        $vente = $this->vendre([['produit_id' => $this->panneau->id, 'quantite' => 3]], [['mode' => 'especes', 'montant' => 225000]]);
        $ligne = $vente->lignes->first();

        $retour = $this->caisse->retourner($vente, $this->session, $this->caissier, [$ligne->id => 1], 'Panneau fissuré');

        $vente->refresh();
        $this->assertEquals(75000, (float) $retour->montant_rembourse);
        $this->assertEquals(150000, $vente->netAPayer());
        $this->assertEquals(0, $vente->resteDu());
        $this->assertSame(8.0, $this->panneau->stockDans($this->depot));
        $this->assertEquals(20000 + 225000 - 75000, $this->session->especesAttendues());

        // On ne peut pas retourner plus que vendu
        $this->expectException(CaisseException::class);
        $this->caisse->retourner($vente, $this->session, $this->caissier, [$ligne->id => 3], 'Encore');
    }

    public function test_retour_avec_remise_proratisee(): void
    {
        // 2 panneaux = 150 000, remise 10 000 → total 140 000
        $vente = $this->vendre([['produit_id' => $this->panneau->id, 'quantite' => 2]], [['mode' => 'especes', 'montant' => 140000]], remise: 10000);
        $retour = $this->caisse->retourner($vente, $this->session, $this->caissier, [$vente->lignes->first()->id => 1], 'Erreur');

        $this->assertEquals(70000, (float) $retour->montant_rembourse);
    }

    public function test_retour_sur_vente_a_credit_reduit_la_dette_avant_de_rembourser(): void
    {
        $client = Client::create(['nom' => 'Mme Said', 'plafond_credit' => 200000]);
        $vente = $this->vendre([['produit_id' => $this->panneau->id, 'quantite' => 2]], [['mode' => 'especes', 'montant' => 100000]], $client);
        $this->assertEquals(50000, $vente->resteDu());

        $retour = $this->caisse->retourner($vente, $this->session, $this->caissier, [$vente->lignes->first()->id => 1], 'Trop commandé');

        // Net 75 000, déjà payé 100 000 → on rembourse 25 000
        $this->assertEquals(25000, (float) $retour->montant_rembourse);
        $this->assertEquals(0, $vente->fresh()->resteDu());
    }

    public function test_cloture_calcule_l_ecart(): void
    {
        $this->vendre([['produit_id' => $this->panneau->id, 'quantite' => 1]], [['mode' => 'especes', 'montant' => 75000]]);
        $this->vendre([['produit_id' => $this->cable->id, 'quantite' => 10]], [['mode' => 'mvola', 'montant' => 10000]]);

        $session = $this->caisse->cloturer($this->session, 94000, 'Il manque 1 000');

        $this->assertEquals(95000, (float) $session->especes_attendues);   // 20 000 + 75 000
        $this->assertEquals(-1000, (float) $session->ecart);
        $this->assertFalse($session->estOuverte());

        $this->expectException(CaisseException::class);
        $this->vendre([['produit_id' => $this->panneau->id, 'quantite' => 1]], [['mode' => 'especes', 'montant' => 75000]]);
    }

    public function test_une_seule_caisse_ouverte_par_utilisateur(): void
    {
        $this->expectException(CaisseException::class);
        $this->caisse->ouvrir($this->caissier, $this->depot, 0);
    }
}
