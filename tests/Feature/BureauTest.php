<?php

namespace Tests\Feature;

use App\Enums\ModePaiement;
use App\Enums\Role;
use App\Enums\StatutCommandeAchat;
use App\Enums\StatutDevis;
use App\Enums\TypeMouvement;
use App\Models\Client;
use App\Models\CommandeAchat;
use App\Models\Depot;
use App\Models\Devis;
use App\Models\Fournisseur;
use App\Models\Produit;
use App\Models\User;
use App\Services\AchatService;
use App\Services\CaisseException;
use App\Services\CaisseService;
use App\Services\DevisService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BureauTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Depot $depot;

    private Client $client;

    private Produit $onduleur;

    private Produit $panneau;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => Role::Admin]);
        $this->depot = Depot::create(['nom' => 'Magasin', 'code' => 'MAG', 'principal' => true]);
        $this->client = Client::create(['nom' => 'Ministère de l\'Éducation', 'type' => 'administration']);
        $this->onduleur = Produit::factory()->create(['prix_vente' => 355000]);
        $this->panneau = Produit::factory()->create(['prix_vente' => 75000]);
        app(StockService::class)->mouvement($this->onduleur, $this->depot, TypeMouvement::Entree, 5, 260000);
        app(StockService::class)->mouvement($this->panneau, $this->depot, TypeMouvement::Entree, 20, 55000);
    }

    private function devis(): Devis
    {
        $devis = Devis::create([
            'client_id' => $this->client->id, 'user_id' => $this->admin->id, 'objet' => 'Kit solaire 3 kVA',
            'statut' => StatutDevis::Envoye, 'date_devis' => today(), 'valable_jusqu_au' => today()->addDays(30), 'remise' => 20000,
        ]);
        $devis->lignes()->createMany([
            ['produit_id' => $this->onduleur->id, 'designation' => 'Onduleur hybride 3 kVA', 'quantite' => 1, 'prix_unitaire' => 340000],
            ['produit_id' => $this->panneau->id, 'designation' => 'Panneau 450 W', 'quantite' => 6, 'prix_unitaire' => 72000],
            ['produit_id' => null, 'designation' => 'Main d\'œuvre installation', 'quantite' => 1, 'prix_unitaire' => 80000],
        ]);
        $devis->recalculer();

        return $devis->fresh();
    }

    public function test_les_totaux_du_devis_sont_calcules(): void
    {
        $devis = $this->devis();

        $this->assertEquals(340000 + 6 * 72000 + 80000, (float) $devis->sous_total);  // 852 000
        $this->assertEquals(832000, (float) $devis->total);
        $this->assertMatchesRegularExpression('/^D\d{2}-\d{6}$/', $devis->numero);
    }

    public function test_conversion_du_devis_en_facture_avec_acompte_mobile_money(): void
    {
        $devis = $this->devis();

        $vente = app(DevisService::class)->convertirEnFacture(
            $devis, $this->admin, $this->depot,
            [['mode' => 'mvola', 'montant' => 400000, 'reference' => 'MV-ACOMPTE']],
        );

        $this->assertEquals(832000, (float) $vente->total);
        $this->assertEquals(432000, $vente->resteDu());
        $this->assertNull($vente->session_caisse_id);                 // facture du bureau
        $this->assertNotNull($vente->date_echeance);
        $this->assertSame(StatutDevis::Facture, $devis->fresh()->statut);
        $this->assertSame($vente->id, $devis->fresh()->vente_id);
        $this->assertSame(4.0, $this->onduleur->stockDans($this->depot));
        $this->assertSame(14.0, $this->panneau->stockDans($this->depot));
        $this->assertCount(3, $vente->lignes);                         // la main d'œuvre est bien facturée…
        $this->assertNull($vente->lignes->firstWhere('designation', 'Main d\'œuvre installation')->produit_id); // …sans stock

        $this->expectException(CaisseException::class);               // pas de double facturation
        app(DevisService::class)->convertirEnFacture($devis, $this->admin, $this->depot);
    }

    public function test_les_especes_au_bureau_exigent_une_caisse_ouverte(): void
    {
        $this->expectException(CaisseException::class);
        app(DevisService::class)->convertirEnFacture($this->devis(), $this->admin, $this->depot, [['mode' => 'especes', 'montant' => 100000]]);
    }

    public function test_encaissement_par_virement_au_bureau_sans_caisse(): void
    {
        $vente = app(DevisService::class)->convertirEnFacture($this->devis(), $this->admin, $this->depot);

        app(CaisseService::class)->encaisser($vente, null, $this->admin, ModePaiement::Virement, 832000, 'VIR-123');

        $this->assertEquals(0, $vente->fresh()->resteDu());
        $this->assertEquals(0, $this->client->encoursCredit());
    }

    public function test_un_caissier_ne_peut_pas_facturer(): void
    {
        $this->expectException(CaisseException::class);
        app(CaisseService::class)->facturer(User::factory()->create(['role' => Role::Caissier]), $this->client, $this->depot,
            [['produit_id' => null, 'designation' => 'Service', 'quantite' => 1, 'prix_unitaire' => 1000]]);
    }

    public function test_reception_avec_frais_d_approche_et_cump(): void
    {
        $batterie = Produit::factory()->create(['prix_vente' => 285000]); // pas encore en stock
        $commande = CommandeAchat::create([
            'fournisseur_id' => Fournisseur::create(['nom' => 'Solar Dubai', 'devise' => 'USD'])->id,
            'user_id' => $this->admin->id, 'date_commande' => today(), 'devise' => 'USD', 'taux_change' => 450,
            'frais_transport' => 90000, 'frais_douane' => 120000, 'frais_transit' => 30000, 'frais_autres' => 0,
        ]);
        $commande->lignes()->createMany([
            ['produit_id' => $batterie->id, 'quantite' => 10, 'prix_unitaire' => 400],      // 4 000 USD = 1 800 000 KMF
            ['produit_id' => $this->panneau->id, 'quantite' => 10, 'prix_unitaire' => 100], // 1 000 USD =   450 000 KMF
        ]);

        // marchandises 2 250 000 + frais 240 000 → coefficient 2 490 000 / 2 250 000 = 1,1067
        $this->assertEqualsWithDelta(1.1067, $commande->fresh()->coefficientApproche(), 0.0001);

        $achat = app(AchatService::class);
        $achat->passerCommande($commande->fresh());

        $ligneBatterie = $commande->lignes()->where('produit_id', $batterie->id)->first();
        $reception = $achat->receptionner($commande->fresh(), $this->admin, $this->depot, [$ligneBatterie->id => 4], 'BL-77');

        $this->assertSame(StatutCommandeAchat::Partielle, $commande->fresh()->statut);
        $this->assertEquals(round(400 * 450 * 1.1067, 2), (float) $reception->lignes->first()->cout_unitaire); // 199 206
        $this->assertEquals(round(400 * 450 * 1.1067, 2), (float) $batterie->fresh()->prix_achat);
        $this->assertSame(4.0, $batterie->stockDans($this->depot));

        // On ne reçoit pas plus que commandé
        try {
            $achat->receptionner($commande->fresh(), $this->admin, $this->depot, [$ligneBatterie->id => 7]);
            $this->fail('Réception excédentaire acceptée');
        } catch (CaisseException) {
        }

        // Le reste arrive : la commande est soldée
        $lignePanneau = $commande->lignes()->where('produit_id', $this->panneau->id)->first();
        $achat->receptionner($commande->fresh(), $this->admin, $this->depot, [$ligneBatterie->id => 6, $lignePanneau->id => 10]);
        $this->assertSame(StatutCommandeAchat::Recue, $commande->fresh()->statut);
        $this->assertSame(30.0, $this->panneau->stockDans($this->depot));
        // CUMP panneau : (20 × 55 000 + 10 × 49 801,5) / 30
        $this->assertEqualsWithDelta((20 * 55000 + 10 * round(100 * 450 * 1.1067, 2)) / 30, (float) $this->panneau->fresh()->prix_achat, 0.01);

        $this->expectException(CaisseException::class);
        $achat->annuler($commande->fresh());
    }

    public function test_les_fiches_affichent_les_vrais_montants(): void
    {
        $this->withoutVite();
        $vente = app(DevisService::class)->convertirEnFacture($this->devis(), $this->admin, $this->depot);

        $this->actingAs($this->admin)->get('/admin/ventes/'.$vente->id)
            ->assertOk()->assertSee('832 000 KMF')->assertSee('Facture du bureau');
        $this->actingAs($this->admin)->get(route('documents.facture', $vente))
            ->assertOk()->assertSee('RESTE À PAYER')->assertSee('832 000');
        $this->actingAs($this->admin)->get(route('documents.facture', [$vente, 'pdf' => 1]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        $commande = CommandeAchat::create([
            'fournisseur_id' => Fournisseur::create(['nom' => 'Y', 'devise' => 'USD'])->id, 'user_id' => $this->admin->id,
            'date_commande' => today(), 'devise' => 'USD', 'taux_change' => 500, 'frais_douane' => 50000, 'statut' => 'commandee',
        ]);
        $commande->lignes()->create(['produit_id' => $this->panneau->id, 'quantite' => 10, 'prix_unitaire' => 100]); // 500 000 KMF + 50 000

        $this->actingAs($this->admin)->get('/admin/commandes-fournisseurs/'.$commande->id)
            ->assertOk()
            ->assertSee('550 000 KMF')     // coût total au magasin
            ->assertSee('× 1,100')          // coefficient
            ->assertSee('55 000 KMF');      // revient unitaire = 100 × 500 × 1,1
    }

    public function test_on_ne_commande_pas_un_brouillon_vide(): void
    {
        $commande = CommandeAchat::create([
            'fournisseur_id' => Fournisseur::create(['nom' => 'X'])->id, 'user_id' => $this->admin->id, 'date_commande' => today(),
        ]);

        $this->expectException(CaisseException::class);
        app(AchatService::class)->passerCommande($commande);
    }
}
