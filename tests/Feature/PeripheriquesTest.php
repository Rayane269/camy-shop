<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Services\Peripheriques\PosteCaisse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Poste Debian de la caisse : afficheur client relayé par le serveur, état des appareils. */
class PeripheriquesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['peripheriques.url' => 'http://192.168.8.102:5000', 'peripheriques.cle' => 'secret', 'peripheriques.afficheur' => 'debian']);
    }

    public function test_la_page_de_vente_relaie_le_panier_a_l_afficheur(): void
    {
        Http::fake(['192.168.8.102:5000/*' => Http::response(['ok' => true])]);
        $caissier = User::factory()->create(['role' => Role::Caissier]);

        $this->actingAs($caissier)->postJson('/afficheur', [
            'statut' => 'vente', 'total' => 7850, 'derniere' => 'Gomme', 'pirate' => 'ignoré',
            'lignes' => [['nom' => 'Maths CM2', 'quantite' => 1, 'total' => 7500], ['nom' => 'Gomme', 'quantite' => 1, 'total' => 50]],
        ])->assertNoContent();

        Http::assertSent(fn (Request $r) => $r->url() === 'http://192.168.8.102:5000/afficher'
            && $r->hasHeader('X-Cle', 'secret')
            && $r['statut'] === 'vente' && $r['total'] == 7850 && ! isset($r['pirate']));
    }

    public function test_un_afficheur_eteint_ne_bloque_pas_la_caisse(): void
    {
        Http::fake(['192.168.8.102:5000/*' => fn () => throw new ConnectionException('timeout')]);
        $caissier = User::factory()->create(['role' => Role::Caissier]);

        $this->actingAs($caissier)->postJson('/afficheur', ['statut' => 'accueil'])->assertNoContent();
    }

    public function test_la_balise_afficheur_n_apparait_qu_en_mode_debian(): void
    {
        $caissier = User::factory()->create(['role' => Role::Caissier]);
        $this->actingAs($caissier)->get('/')->assertSee('name="camy-afficheur"', false);

        config(['peripheriques.afficheur' => 'navigateur']);
        $this->actingAs($caissier)->get('/')->assertDontSee('name="camy-afficheur"', false);
        $this->assertFalse(app(PosteCaisse::class)->afficher(['statut' => 'accueil']));
    }

    public function test_page_peripheriques_avec_l_etat_du_poste(): void
    {
        Http::fake(['192.168.8.102:5000/sante' => Http::response([
            'ok' => true,
            'imprimante' => ['chemin' => '/dev/lp0', 'presente' => true, 'ecriture' => true],
            'afficheur' => ['actif' => true, 'port' => '/dev/ttyUSB0', 'present' => true, 'protocole' => 'epson', 'vitesse' => 9600, 'ports_detectes' => ['/dev/ttyUSB0']],
        ])]);
        $admin = User::factory()->create(['role' => Role::Admin]);

        $this->actingAs($admin)->get('/admin/peripheriques')->assertOk()
            ->assertSee('Périphériques de caisse')->assertSee('/dev/ttyUSB0')->assertSee('/dev/lp0');
        $this->actingAs(User::factory()->create(['role' => Role::Caissier]))->get('/admin/peripheriques')->assertRedirect(route('caisse.accueil'));
    }
}
