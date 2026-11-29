<?php

namespace Tests\Feature;

use App\Enums\ModePaiement;
use App\Enums\Role;
use App\Enums\StatutCommandeClient;
use App\Enums\TypeMouvement;
use App\Livewire\Caisse\Accueil;
use App\Livewire\Caisse\Commandes;
use App\Livewire\Caisse\NouvelleVente;
use App\Models\Client;
use App\Models\CommandeClient;
use App\Models\Depot;
use App\Models\ListeScolaire;
use App\Models\Produit;
use App\Models\User;
use App\Models\Vente;
use App\Services\AcompteService;
use App\Services\CommandeClientService;
use App\Services\StockService;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ReferentielSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Parcours de la caisse propres à la librairie : listes scolaires, réservations, livraisons. */
class CaisseLibrairieTest extends TestCase
{
    use RefreshDatabase;

    private User $caissier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([ReferentielSeeder::class, DemoSeeder::class]);
        $this->caissier = User::factory()->create(['role' => Role::Caissier]);
        Livewire::actingAs($this->caissier)->test(Accueil::class)->set('fondInitial', 5000)->call('ouvrir');
    }

    public function test_la_liste_de_l_ecole_passe_au_panier_d_un_clic(): void
    {
        $liste = ListeScolaire::where('niveau', 'CM2')->firstOrFail();

        $vente = Livewire::actingAs($this->caissier)->test(NouvelleVente::class)
            ->set('panneauListe', true)
            ->set('rechercheListe', 'CM2')
            ->assertSee($liste->ecole)
            ->call('chargerListe', $liste->id)
            ->assertDispatched('toast', type: 'succes');

        $attendu = $liste->lignes()->whereNotNull('produit_id')->where('facultatif', false)->count();
        $this->assertCount($attendu, $vente->get('panier'));
        $this->assertEquals($liste->prixPour(), $vente->instance()->sousTotal);
    }

    public function test_reserver_puis_livrer_en_utilisant_l_acompte(): void
    {
        $manuel = Produit::where('reference', 'MAN-MATH-6')->first(); // en rupture : on le réserve
        $client = Client::where('nom', 'Mme Fatima Said')->first();

        Livewire::actingAs($this->caissier)->test(NouvelleVente::class)
            ->call('scanner', 'MAN-MATH-6')
            ->call('choisirModeClient', 'fidele')
            ->call('choisirClient', $client->id)
            ->set('paiements.0.montant', 5000)
            ->set('panneauCommande', true)
            ->call('enregistrerCommande')
            ->assertDispatched('toast', type: 'succes')
            ->assertDispatched('imprimer')     // reçu d'acompte
            ->assertSet('panier', []);

        $commande = CommandeClient::sole();
        $this->assertEquals(13000, (float) $commande->total);
        $this->assertEquals(5000, $client->soldeAcompte());
        $this->assertSame(0, Vente::count());

        // Page Commandes : prête, puis livraison (scan du reçu)
        Livewire::actingAs($this->caissier)->test(Commandes::class)
            ->assertSee($commande->numero)
            ->call('marquerPrete', $commande->id)
            ->assertSee('WhatsApp')
            ->call('scanner', $commande->numero)
            ->assertRedirect(route('caisse.vente', ['commande' => $commande->id]));

        // Le livre est arrivé
        app(StockService::class)->mouvement($manuel, Depot::principal(), TypeMouvement::Entree, 10, 9000);

        Livewire::actingAs($this->caissier)->withQueryParams(['commande' => $commande->id])->test(NouvelleVente::class)
            ->assertSet('clientId', $client->id)
            ->assertSet('paiements.0.mode', 'acompte')
            ->assertSet('paiements.0.montant', 5000.0)
            ->set('paiements.1.montant', 8000)
            ->call('valider')
            ->assertDispatched('imprimer');

        $this->assertSame(StatutCommandeClient::Livree, $commande->fresh()->statut);
        $this->assertSame('Payée', Vente::sole()->statut);
        $this->assertEquals(0, $client->soldeAcompte());
    }

    public function test_reservation_refusee_sans_client(): void
    {
        Livewire::actingAs($this->caissier)->test(NouvelleVente::class)
            ->call('scanner', 'MAN-MATH-6')
            ->call('enregistrerCommande')
            ->assertDispatched('toast', type: 'erreur');

        $this->assertSame(0, CommandeClient::count());
    }

    public function test_pages_de_l_espace_caisse(): void
    {
        $commande = CommandeClient::first() ?? app(CommandeClientService::class)->creer(
            Client::where('nom', 'Mme Fatima Said')->first(), [['produit_id' => Produit::first()->id, 'quantite' => 1]], $this->caissier);
        $acompte = app(AcompteService::class)->verser($commande->client, 1000, ModePaiement::Mvola, $this->caissier, commande: $commande);

        $this->actingAs($this->caissier)->get('/commandes')->assertOk()->assertSee($commande->numero);
        $this->actingAs($this->caissier)->get(route('caisse.recu-acompte', $acompte))->assertOk()->assertSee('REÇU D\'ACOMPTE')->assertSee($commande->numero);
        $this->actingAs($this->caissier)->get('/vente?commande='.$commande->id)->assertOk()->assertSee('Livraison de la commande');
        $this->actingAs($this->caissier)->get('/ventes?retour='.$commande->numero)->assertRedirect(route('caisse.vente', ['commande' => $commande->id]));
    }
}
