<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Jobs\EnvoyerRapportCloture;
use App\Livewire\Auth\Connexion;
use App\Livewire\Caisse\Accueil;
use App\Livewire\Caisse\Cloture;
use App\Livewire\Caisse\DetailVente;
use App\Livewire\Caisse\NouvelleVente;
use App\Mail\RapportCloture;
use App\Models\Client;
use App\Models\Depot;
use App\Models\Produit;
use App\Models\SessionCaisse;
use App\Models\User;
use App\Models\Vente;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ReferentielSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class EspaceCaisseTest extends TestCase
{
    use RefreshDatabase;

    private User $caissier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([ReferentielSeeder::class, DemoSeeder::class]);
        $this->caissier = User::factory()->create(['role' => Role::Caissier, 'password' => 'secret123']);
    }

    private function ouvrirCaisse(): SessionCaisse
    {
        Livewire::actingAs($this->caissier)->test(Accueil::class)
            ->set('fondInitial', 10000)
            ->call('ouvrir')
            ->assertRedirect(route('caisse.vente'));

        return SessionCaisse::ouvertePour($this->caissier);
    }

    public function test_connexion_renvoie_chacun_vers_son_espace(): void
    {
        Livewire::test(Connexion::class)
            ->set('email', $this->caissier->email)->set('password', 'secret123')
            ->call('connecter')
            ->assertRedirect(route('caisse.accueil'));

        auth()->logout();
        $admin = User::factory()->create(['role' => Role::Admin, 'password' => 'secret123']);
        Livewire::test(Connexion::class)
            ->set('email', $admin->email)->set('password', 'secret123')
            ->call('connecter')
            ->assertRedirect('/admin');

        auth()->logout();
        Livewire::test(Connexion::class)
            ->set('email', $admin->email)->set('password', 'mauvais')
            ->call('connecter')
            ->assertHasErrors('email');
    }

    public function test_vente_complete_avec_la_douchette(): void
    {
        $session = $this->ouvrirCaisse();
        $cahier = Produit::where('reference', 'CAH-96-GC')->first(); // 350 KMF, prix gros 300 dès 12
        $paquet = $cahier->conditionnements()->where('nom', 'Paquet de 10')->first(); // 3 200 KMF
        $livre = Produit::where('reference', 'MAN-MATH-CM2')->first(); // 7 500 KMF

        $vente = Livewire::actingAs($this->caissier)->test(NouvelleVente::class)
            ->call('scanner', '3020120014142')   // un cahier
            ->call('scanner', '3020120014142')   // un deuxième
            ->call('scanner', '3020120014159')   // un paquet de 10
            ->call('scanner', '978-2-01-117445-1') // le manuel par son ISBN
            ->assertDispatched('bip', type: 'ok')
            ->assertSet('panier.p'.$cahier->id.'.quantite', 2)
            ->assertSet('panier.p'.$cahier->id.'c'.$paquet->id.'.quantite', 1)
            ->assertSet('panier.p'.$livre->id.'.quantite', 1);

        // 12 cahiers à l'unité : le prix gros s'applique tout seul
        $vente->set('panier.p'.$cahier->id.'.quantite', 12)
            ->assertSet('panier.p'.$cahier->id.'.prix', 300.0)
            ->set('panier.p'.$cahier->id.'.quantite', 2)
            ->assertSet('panier.p'.$cahier->id.'.prix', 350.0)
            ->set('paiements.0.montant', 10000)
            ->call('ajouterPaiement', 'mvola')
            ->set('paiements.1.montant', 2000)
            ->set('paiements.1.reference', 'MV-1')
            ->call('valider')
            ->assertDispatched('imprimer')
            ->assertSet('panier', [])
            ->assertSet('derniereVente.rendu', 600.0);

        $vente = Vente::first();
        $this->assertEquals(11400, (float) $vente->total); // 2 × 350 + 3 200 + 7 500
        $this->assertSame($session->id, $vente->session_caisse_id);
        $this->assertSame('MV-1', $vente->paiements()->where('mode', 'mvola')->value('reference'));
        $this->assertEquals(4, $vente->nombreArticles());
        // 2 cahiers + 10 du paquet sortis du stock des rayons (300 au départ)
        $this->assertEquals(288, $cahier->stockDans(Depot::principal()));
    }

    public function test_remise_choisie_parmi_les_pourcentages(): void
    {
        $this->ouvrirCaisse();

        Livewire::actingAs($this->caissier)->test(NouvelleVente::class)
            ->call('scanner', 'MAN-MATH-CM2')               // 7 500 KMF
            ->call('choisirRemise', 15)
            ->assertSet('remise', 15.0)
            ->assertSee('15 %')
            ->call('montantExact')
            ->assertSet('paiements.0.montant', 6375.0)
            ->call('valider');

        $vente = Vente::first();
        $this->assertEquals(1125, (float) $vente->remise);
        $this->assertEquals(15, (float) $vente->remise_pourcentage);
        $this->actingAs($this->caissier)->get(route('caisse.ticket', $vente))->assertSee('Remise 15 %');
    }

    public function test_code_inconnu_fait_un_bip_d_erreur(): void
    {
        $this->ouvrirCaisse();

        Livewire::actingAs($this->caissier)->test(NouvelleVente::class)
            ->call('scanner', '0000000')
            ->assertDispatched('bip', type: 'erreur')
            ->assertSet('panier', []);
    }

    public function test_client_fidele_cree_a_la_volee(): void
    {
        $this->ouvrirCaisse();

        Livewire::actingAs($this->caissier)->test(NouvelleVente::class)
            ->call('choisirModeClient', 'fidele')
            ->set('rechercheClient', '3312345')
            ->set('nouveauClientNom', 'Ahmed Said')
            ->call('creerClient')
            ->assertSet('clientId', Client::where('nom', 'Ahmed Said')->value('id'));

        $this->assertDatabaseHas('clients', ['nom' => 'Ahmed Said', 'telephone' => '3312345']);
    }

    public function test_scanner_retour_ouvre_la_vente(): void
    {
        $this->ouvrirCaisse();
        Livewire::actingAs($this->caissier)->test(NouvelleVente::class)
            ->call('scanner', 'STY-BIC-B')->call('montantExact')->call('valider');
        $vente = Vente::first();

        $this->actingAs($this->caissier)->get('/ventes?retour='.$vente->numero)
            ->assertRedirect(route('caisse.ventes.show', ['vente' => $vente, 'retour' => 1]));

        Livewire::actingAs($this->caissier)->test(DetailVente::class, ['vente' => $vente])
            ->set('quantitesRetour.'.$vente->lignes->first()->id, 1)
            ->set('motif', 'Ne fonctionne pas')
            ->call('retourner');

        $this->assertEquals(100, (float) $vente->fresh()->total_retourne);
    }

    public function test_cloture_met_le_rapport_en_file_d_attente(): void
    {
        Queue::fake();
        $this->ouvrirCaisse();

        Livewire::actingAs($this->caissier)->test(Cloture::class)
            ->set('billets.5000', 2)
            ->assertSet('especesComptees', 10000)
            ->call('cloturer')
            ->assertSet('sessionClotureeId', fn ($id) => $id !== null);

        Queue::assertPushed(EnvoyerRapportCloture::class);
    }

    public function test_le_rapport_part_par_email_si_une_adresse_est_configuree(): void
    {
        Mail::fake();
        config(['boutique.email_rapport' => 'patron@example.com']);
        $session = SessionCaisse::create(['user_id' => $this->caissier->id, 'depot_id' => Depot::first()->id, 'ouverte_le' => now(), 'fermee_le' => now(), 'ecart' => -500]);

        (new EnvoyerRapportCloture($session))->handle();

        Mail::assertSent(RapportCloture::class, fn ($m) => $m->hasTo('patron@example.com'));
    }

    public function test_le_ticket_porte_un_code_barre(): void
    {
        $this->ouvrirCaisse();
        Livewire::actingAs($this->caissier)->test(NouvelleVente::class)
            ->call('scanner', 'STY-BIC-B')->call('montantExact')->call('valider');

        $this->actingAs($this->caissier)->get(route('caisse.ticket', Vente::first()))
            ->assertOk()->assertSee('<svg', false)->assertSee(Vente::first()->numero);
    }
}
