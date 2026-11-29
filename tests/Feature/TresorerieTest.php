<?php

namespace Tests\Feature;

use App\Enums\CategorieOperation;
use App\Enums\ModePaiement;
use App\Enums\Role;
use App\Enums\TypeMouvement;
use App\Livewire\Caisse\Cloture;
use App\Models\Client;
use App\Models\CommandeAchat;
use App\Models\CompteTresorerie;
use App\Models\Depot;
use App\Models\Fournisseur;
use App\Models\OperationTresorerie;
use App\Models\Produit;
use App\Models\SessionCaisse;
use App\Models\User;
use App\Services\AchatService;
use App\Services\CaisseException;
use App\Services\CaisseService;
use App\Services\RapportService;
use App\Services\StockService;
use App\Services\TresorerieService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TresorerieTest extends TestCase
{
    use RefreshDatabase;

    private TresorerieService $tresorerie;

    private CaisseService $caisse;

    private User $caissier;

    private User $admin;

    private SessionCaisse $session;

    private Produit $panneau;   // 75 000 KMF, coût 55 000

    private CompteTresorerie $compteCaisse;

    private CompteTresorerie $banque;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tresorerie = app(TresorerieService::class);
        $this->caisse = app(CaisseService::class);
        $depot = Depot::create(['nom' => 'Magasin', 'code' => 'MAG', 'principal' => true]);
        $this->caissier = User::factory()->create(['role' => Role::Caissier]);
        $this->admin = User::factory()->create(['role' => Role::Admin]);
        $this->panneau = Produit::factory()->create(['prix_vente' => 75000]);
        app(StockService::class)->mouvement($this->panneau, $depot, TypeMouvement::Entree, 10, 55000);
        $this->session = $this->caisse->ouvrir($this->caissier, $depot, 20000);
        $this->compteCaisse = CompteTresorerie::caisse();
        $this->banque = CompteTresorerie::pourMode(ModePaiement::Virement);
    }

    private function vendre(array $paiements, int $quantite = 1)
    {
        return $this->caisse->vendre($this->session, $this->caissier, Client::comptoir(),
            [['produit_id' => $this->panneau->id, 'quantite' => $quantite]], $paiements);
    }

    public function test_comptes_par_defaut_et_routage_des_modes(): void
    {
        $this->assertSame(4, CompteTresorerie::count());
        $this->assertSame('Caisse du magasin', $this->compteCaisse->nom);
        $this->assertSame('MVola', CompteTresorerie::pourMode(ModePaiement::Mvola)->nom);
        $this->assertSame('Banque', CompteTresorerie::pourMode(ModePaiement::Cheque)->nom);
    }

    public function test_les_ventes_alimentent_les_comptes_automatiquement(): void
    {
        // 75 000 + 75 000 : 100 000 en espèces (monnaie rendue déduite) + 50 000 en MVola
        $this->vendre([['mode' => 'especes', 'montant' => 110000], ['mode' => 'mvola', 'montant' => 50000, 'reference' => 'MV123']], 2);

        $this->assertEquals(100000, $this->compteCaisse->solde());
        $this->assertEquals(50000, CompteTresorerie::pourMode(ModePaiement::Mvola)->solde());
        $op = OperationTresorerie::where('reference', 'MV123')->first();
        $this->assertSame(CategorieOperation::Encaissement, $op->categorie);
        $this->assertStringStartsWith('Vente V', $op->libelle);
    }

    public function test_retour_rembourse_et_ecart_de_cloture(): void
    {
        $vente = $this->vendre([['mode' => 'especes', 'montant' => 75000]]);
        $this->caisse->retourner($vente, $this->session, $this->caissier, [$vente->lignes->first()->id => 1], 'Erreur de modèle');
        $this->assertEquals(0, $this->compteCaisse->solde());

        // Attendu : 20 000 de fond. Compté : 19 000 → manquant de 1 000
        $this->caisse->cloturer($this->session, 19000);
        $ecart = OperationTresorerie::where('categorie', CategorieOperation::EcartCaisse)->sole();
        $this->assertEquals(-1000, (float) $ecart->montant);
        $this->assertEquals(-1000, $this->compteCaisse->solde());
    }

    public function test_sortie_de_caisse_reduit_les_especes_attendues(): void
    {
        $this->vendre([['mode' => 'especes', 'montant' => 75000]]);
        $this->assertEquals(95000, $this->session->especesAttendues());

        $this->tresorerie->sortieDeCaisse($this->session, CategorieOperation::Transport, 3000, 'Taxi livraison Mitsamiouli', $this->caissier);

        $this->assertEquals(92000, $this->session->fresh()->especesAttendues());
        $this->assertEquals(72000, $this->compteCaisse->solde());
        $this->assertEquals(3000, $this->session->totalSorties());

        $this->expectException(CaisseException::class);   // plus que le tiroir
        $this->tresorerie->sortieDeCaisse($this->session, CategorieOperation::Divers, 500000, 'Trop', $this->caissier);
    }

    public function test_depense_transfert_apport_et_annulation(): void
    {
        $this->tresorerie->apportRetrait($this->compteCaisse, CategorieOperation::Apport, 500000, $this->admin);
        $loyer = $this->tresorerie->depense($this->compteCaisse, CategorieOperation::Loyer, 150000, 'Loyer novembre', $this->admin);
        $this->tresorerie->transferer($this->compteCaisse, $this->banque, 200000, $this->admin, libelle: 'Dépôt BDC');

        $this->assertEquals(150000, $this->compteCaisse->solde());
        $this->assertEquals(200000, $this->banque->solde());

        // Saisie erronée : contre-opération (rien n'est effacé)
        $this->tresorerie->annuler($loyer, $this->admin, 'payé par virement');
        $this->assertEquals(300000, $this->compteCaisse->solde());
        $this->assertFalse($loyer->fresh()->peutEtreAnnulee());

        // Un transfert s'annule des deux côtés
        $transfert = OperationTresorerie::whereNotNull('transfert_id')->first();
        $this->tresorerie->annuler($transfert, $this->admin, 'erreur');
        $this->assertEquals(500000, $this->compteCaisse->solde());
        $this->assertEquals(0, $this->banque->solde());

        $this->expectException(CaisseException::class);
        $this->tresorerie->depense($this->compteCaisse, CategorieOperation::Encaissement, 1000, 'pas une dépense', $this->admin);
    }

    public function test_une_vente_ne_s_annule_pas_depuis_la_tresorerie(): void
    {
        $this->vendre([['mode' => 'especes', 'montant' => 75000]]);
        $this->expectException(CaisseException::class);
        $this->tresorerie->annuler(OperationTresorerie::first(), $this->admin, 'non');
    }

    public function test_paiement_fournisseur_en_plusieurs_fois(): void
    {
        $commande = CommandeAchat::create([
            'fournisseur_id' => Fournisseur::create(['nom' => 'Solar Dubai', 'devise' => 'USD'])->id,
            'user_id' => $this->admin->id, 'date_commande' => today(), 'devise' => 'USD', 'taux_change' => 450,
        ]);
        $commande->lignes()->create(['produit_id' => $this->panneau->id, 'quantite' => 10, 'prix_unitaire' => 100]); // 450 000 KMF
        app(AchatService::class)->passerCommande($commande->fresh());

        $this->tresorerie->payerFournisseur($commande, $this->banque, 200000, $this->admin, reference: 'SWIFT 1');
        $this->assertEquals(250000, $commande->fresh()->resteAPayer());

        $this->tresorerie->payerFournisseur($commande, $this->banque, 250000, $this->admin);
        $this->assertEquals(0, $commande->fresh()->resteAPayer());
        $this->assertEquals(-450000, $this->banque->solde());

        $this->expectException(CaisseException::class);
        $this->tresorerie->payerFournisseur($commande, $this->banque, 1000, $this->admin);
    }

    public function test_rattrapage_de_l_historique_idempotent(): void
    {
        $this->vendre([['mode' => 'especes', 'montant' => 75000]]);
        OperationTresorerie::query()->delete();

        $this->assertSame(1, $this->tresorerie->rattraperHistorique());
        $this->assertSame(0, $this->tresorerie->rattraperHistorique());
        $this->assertEquals(75000, $this->compteCaisse->solde());
    }

    public function test_sortie_de_caisse_depuis_l_ecran_de_cloture(): void
    {
        $this->vendre([['mode' => 'especes', 'montant' => 75000]]);

        Livewire::actingAs($this->caissier)->test(Cloture::class)
            ->set('sortieCategorie', 'transport')->set('sortieMontant', 2500)->set('sortieLibelle', 'Taxi Itsandra')
            ->call('ajouterSortie')->assertHasNoErrors()
            ->assertSee('Taxi Itsandra');

        $this->assertEquals(92500, $this->session->fresh()->especesAttendues());
        $this->actingAs($this->caissier)->get(route('caisse.rapport', $this->session))->assertOk()->assertSee('Sortie : Taxi Itsandra');
    }

    public function test_pages_admin_tresorerie(): void
    {
        $this->withoutVite();
        $this->vendre([['mode' => 'especes', 'montant' => 75000]]);
        $this->tresorerie->depense($this->compteCaisse, CategorieOperation::Loyer, 50000, 'Loyer novembre', $this->admin);

        $this->actingAs($this->admin)->get('/admin/tresorerie')->assertOk()
            ->assertSee('Caisse du magasin')->assertSee('Loyer novembre')->assertSee('25 000 KMF');
        $this->actingAs($this->admin)->get('/admin/comptes-tresorerie')->assertOk()->assertSee('MVola');
        $this->actingAs($this->caissier)->get('/admin/tresorerie')->assertRedirect();
    }

    public function test_rapport_de_gestion(): void
    {
        // 2 panneaux à 75 000 (coût 55 000) puis retour d'un : CA 75 000, marge 20 000
        $vente = $this->vendre([['mode' => 'especes', 'montant' => 150000]], 2);
        $this->caisse->retourner($vente, $this->session, $this->caissier, [$vente->lignes->first()->id => 1], 'Trop commandé');
        $this->vendre([['mode' => 'mvola', 'montant' => 75000]]);
        $this->tresorerie->depense($this->banque, CategorieOperation::Loyer, 30000, 'Loyer', $this->admin);

        $r = app(RapportService::class)->calculer(today(), today());

        $this->assertSame(2, $r['nb_ventes']);
        $this->assertEquals(150000, $r['chiffre_affaires']);
        $this->assertEquals(110000, $r['cout_marchandises']);
        $this->assertEquals(40000, $r['marge']);
        $this->assertEquals(30000, $r['total_depenses']);
        $this->assertEquals(10000, $r['resultat']);
        $this->assertEquals(2, $r['top_produits']->first()->quantite);
        $this->assertEquals(150000, $r['encaissements']->sum('total'));     // 150 000 − 75 000 remboursés + 75 000
        $this->assertEquals(8 * 55000, $r['stock_valeur']);

        $this->withoutVite();
        $this->actingAs($this->admin)->get('/admin/rapports')->assertOk()->assertSee('40 000 KMF');
        $this->actingAs($this->admin)->get(route('documents.rapport', ['du' => today()->toDateString(), 'au' => today()->toDateString()]))
            ->assertOk()->assertSee('Rapport de gestion')->assertSee('Loyer');
    }
}
