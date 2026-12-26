<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Client;
use App\Models\CommandeClientLigne;
use App\Models\ListeScolaire;
use App\Models\User;
use App\Services\CommandeClientService;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ReferentielSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Deux espaces : « / » pour la caisse, « /admin » pour le back-office. */
class AccesPanneauTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([ReferentielSeeder::class, DemoSeeder::class]);
    }

    private function utilisateur(Role $role, bool $actif = true): User
    {
        return User::factory()->create(['role' => $role, 'actif' => $actif]);
    }

    public function test_un_visiteur_est_envoye_vers_la_connexion(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get('/admin')->assertRedirect(route('login'));
        $this->get('/connexion')->assertOk()->assertSee('Connexion');
    }

    public function test_un_admin_voit_tout_le_back_office_et_la_caisse(): void
    {
        $admin = $this->utilisateur(Role::Admin);
        app(CommandeClientService::class)->creer(
            Client::where('nom', 'Mme Fatima Said')->first(),
            [['produit_id' => 1, 'quantite' => 2]], $admin,
            ListeScolaire::first(), acompte: ['mode' => 'mvola', 'montant' => 500],
        );

        // Les prix de la commande s'affichent (et pas 0 KMF)
        $this->actingAs($admin)->get('/admin/commandes-clients/1')->assertOk()
            ->assertSee(number_format((float) CommandeClientLigne::first()->total, 0, ',', ' ').' KMF');

        foreach (['/admin', '/admin/produits', '/admin/produits/create', '/admin/produits/1', '/admin/produits/1/edit',
            '/admin/mouvements-stock', '/admin/categories', '/admin/marques', '/admin/depots',
            '/admin/fournisseurs', '/admin/clients', '/admin/clients/create', '/admin/users',
            '/admin/ventes', '/admin/sessions-caisse',
            '/admin/devis', '/admin/devis/create', '/admin/devis/1', '/admin/devis/1/edit', '/admin/creances',
            '/admin/commandes-fournisseurs', '/admin/commandes-fournisseurs/create', '/admin/commandes-fournisseurs/1',
            '/admin/commandes-fournisseurs/1/edit', '/admin/clients/1',
            '/impression/devis/1', '/impression/commandes-achat/1', '/impression/clients/1/releve',
            '/impression/etiquettes?produits=1,2&n=2', '/impression/etiquettes?conditionnements=1:5',
            '/admin/listes-scolaires', '/admin/listes-scolaires/create', '/admin/listes-scolaires/1', '/admin/listes-scolaires/1/edit',
            '/impression/listes/1', '/impression/listes/1?pdf=1', '/admin/commandes-clients', '/admin/commandes-clients/1', '/commandes',
            '/', '/ventes', '/clients', '/cloture', '/affichage-client'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_le_caissier_a_son_espace_et_n_entre_pas_dans_l_admin(): void
    {
        $caissier = $this->utilisateur(Role::Caissier);

        foreach (['/', '/ventes', '/clients', '/cloture', '/affichage-client', '/impression/etiquettes?produits=1'] as $url) {
            $this->actingAs($caissier)->get($url)->assertOk();
        }

        // /admin et toutes ses pages le renvoient vers son espace
        $this->actingAs($caissier)->get('/admin')->assertRedirect(route('caisse.accueil'));
        $this->actingAs($caissier)->get('/admin/produits')->assertRedirect(route('caisse.accueil'));
        $this->actingAs($caissier)->get('/admin/users')->assertRedirect(route('caisse.accueil'));
    }

    public function test_sans_caisse_ouverte_la_page_de_vente_renvoie_a_l_accueil(): void
    {
        $this->actingAs($this->utilisateur(Role::Caissier))->get('/vente')->assertRedirect(route('caisse.accueil'));
    }

    public function test_un_magasinier_va_au_back_office_pas_a_la_caisse(): void
    {
        $magasinier = $this->utilisateur(Role::Magasinier);

        $this->actingAs($magasinier)->get('/')->assertRedirect('/admin');
        $this->actingAs($magasinier)->get('/admin/mouvements-stock')->assertOk();
        $this->actingAs($magasinier)->get('/admin/produits/create')->assertOk();
        $this->actingAs($magasinier)->get('/admin/users')->assertForbidden();
        $this->actingAs($magasinier)->get('/admin/ventes')->assertForbidden();
        $this->actingAs($magasinier)->get('/admin/devis')->assertForbidden();
        $this->actingAs($magasinier)->get('/admin/creances')->assertForbidden();
        $this->actingAs($magasinier)->get('/admin/commandes-fournisseurs')->assertOk();
        $this->actingAs($magasinier)->get('/impression/etiquettes?produits=1&n=24')->assertOk()->assertSee('KMF');
    }

    public function test_un_compte_inactif_est_refuse(): void
    {
        $this->actingAs($this->utilisateur(Role::Admin, actif: false))->get('/admin')->assertForbidden();
        $this->actingAs($this->utilisateur(Role::Caissier, actif: false))->get('/')->assertRedirect(route('login'));
    }
}
