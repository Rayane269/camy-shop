<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\TypeMouvement;
use App\Livewire\Caisse\Accueil;
use App\Livewire\Caisse\NouvelleVente;
use App\Models\Client;
use App\Models\Depot;
use App\Models\Produit;
use App\Models\User;
use App\Services\CaisseService;
use App\Services\Impression\ImpressionException;
use App\Services\Impression\ImprimanteTicket;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Impression ESC/POS (Epson TM-T88III) : on capture les octets envoyés dans un fichier. */
class ImprimanteTest extends TestCase
{
    use RefreshDatabase;

    private string $fichier;

    private User $caissier;

    private Produit $produit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->fichier = tempnam(sys_get_temp_dir(), 'ticket');
        config(['imprimante.mode' => 'fichier', 'imprimante.adresse' => $this->fichier, 'imprimante.logo' => true]);

        $this->caissier = User::factory()->create(['role' => Role::Caissier]);
        $depot = Depot::create(['nom' => 'Magasin', 'code' => 'MAG', 'principal' => true]);
        $this->produit = Produit::factory()->create(['nom' => 'Disjoncteur différentiel', 'prix_vente' => 18000, 'code_barre' => '123456']);
        app(StockService::class)->mouvement($this->produit, $depot, TypeMouvement::Entree, 10, 12000);
    }

    protected function tearDown(): void
    {
        @unlink($this->fichier);
        parent::tearDown();
    }

    private function vendre()
    {
        $session = app(CaisseService::class)->ouvrir($this->caissier, Depot::first(), 0);

        return app(CaisseService::class)->vendre($session, $this->caissier, Client::comptoir(),
            [['produit_id' => $this->produit->id, 'quantite' => 2]], [['mode' => 'especes', 'montant' => 40000]]);
    }

    public function test_ticket_escpos_complet(): void
    {
        $vente = $this->vendre();

        app(ImprimanteTicket::class)->imprimerVente($vente, ouvrirTiroir: true);
        $octets = file_get_contents($this->fichier);

        $this->assertStringStartsWith("\x1b@", $octets);                 // ESC @ : initialisation
        $this->assertStringContainsString('LIBRAIRIE CAMY', $octets);
        $this->assertStringContainsString($vente->numero, $octets);
        $this->assertStringContainsString('36 000 KMF', $octets);
        $this->assertStringContainsString('Monnaie rendue', $octets);
        $this->assertStringContainsString("\x1dkI", $octets);              // GS k : code-barre Code 128
        $this->assertStringContainsString("\x1dV", $octets);               // GS V : coupe du papier
        $this->assertStringContainsString("\x1bp", $octets);               // ESC p : impulsion tiroir-caisse
        $this->assertStringContainsString("\x1dv0", $octets);              // GS v 0 : logo
        $this->assertStringContainsString("\x82", $octets);                // « é » encodé (page de code Epson)
    }

    public function test_les_lignes_font_42_colonnes(): void
    {
        $ligne = app(ImprimanteTicket::class)->ligne('Batterie lithium LiFePO4 12,8 V 100 Ah très longue désignation', '285 000');

        $this->assertSame(42, mb_strlen(rtrim($ligne, "\n")));
        $this->assertStringEndsWith("285 000\n", $ligne);
    }

    public function test_mode_debian_envoie_le_ticket_au_service_peripheriques(): void
    {
        config(['imprimante.mode' => 'debian', 'peripheriques.url' => 'http://192.168.8.102:5000', 'peripheriques.cle' => 'secret']);
        Http::fake(['192.168.8.102:5000/*' => Http::response(['ok' => true])]);

        app(ImprimanteTicket::class)->imprimerTest();

        Http::assertSent(fn (Request $r) => $r->url() === 'http://192.168.8.102:5000/imprimer'
            && $r->hasHeader('X-Cle', 'secret')
            && str_contains($r->body(), 'LIBRAIRIE CAMY')
            && str_contains($r->body(), "\x1dV"));     // coupe du papier
    }

    public function test_mode_debian_injoignable_message_clair(): void
    {
        config(['imprimante.mode' => 'debian', 'peripheriques.url' => 'http://192.168.8.102:5000']);
        Http::fake(['192.168.8.102:5000/*' => fn () => throw new ConnectionException('timeout')]);

        $this->expectException(ImpressionException::class);
        $this->expectExceptionMessage('Poste Debian injoignable');
        app(ImprimanteTicket::class)->imprimerTest();
    }

    public function test_la_caisse_imprime_directement_et_ouvre_le_tiroir(): void
    {
        Livewire::actingAs($this->caissier)->test(Accueil::class)->set('fondInitial', 0)->call('ouvrir');

        Livewire::actingAs($this->caissier)->test(NouvelleVente::class)
            ->call('scanner', '123456')
            ->call('montantExact')
            ->call('valider')
            ->assertNotDispatched('imprimer');        // pas de fenêtre d'impression du navigateur

        $this->assertStringContainsString("\x1bp", file_get_contents($this->fichier));
    }

    public function test_imprimante_injoignable_bascule_sur_le_navigateur(): void
    {
        config(['imprimante.mode' => 'reseau', 'imprimante.adresse' => '127.0.0.1', 'imprimante.port' => 9, 'imprimante.delai' => 1]);
        Livewire::actingAs($this->caissier)->test(Accueil::class)->set('fondInitial', 0)->call('ouvrir');

        Livewire::actingAs($this->caissier)->test(NouvelleVente::class)
            ->call('scanner', '123456')
            ->call('montantExact')
            ->call('valider')
            ->assertDispatched('toast', type: 'erreur')
            ->assertDispatched('imprimer');           // repli : ticket par le navigateur
    }

    public function test_usb_message_clair_si_l_imprimante_n_est_pas_branchee(): void
    {
        config(['imprimante.mode' => 'usb', 'imprimante.adresse' => '/dev/usb/lp-absente']);

        try {
            app(ImprimanteTicket::class)->imprimerTest();
            $this->fail('Une exception était attendue');
        } catch (ImpressionException $e) {
            $this->assertStringContainsString('Imprimante USB introuvable (/dev/usb/lp-absente)', $e->getMessage());
        }
    }

    public function test_mode_navigateur_par_defaut(): void
    {
        config(['imprimante.mode' => 'navigateur']);

        $this->assertFalse(app(ImprimanteTicket::class)->estActive());
        $this->expectException(ImpressionException::class);
        app(ImprimanteTicket::class)->imprimerTest();
    }
}
