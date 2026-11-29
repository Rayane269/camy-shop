<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Devis;
use App\Models\MessageEnvoye;
use App\Models\User;
use App\Models\Vente;
use App\Services\MessageService;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ReferentielSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MessageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $caissier;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ReferentielSeeder::class, DemoSeeder::class]);
        $this->admin = User::where('role', 'admin')->first();
        $this->caissier = User::where('email', 'caisse@camy.km')->first();
        $this->client = Client::whereNotNull('telephone')->where('nom', '!=', Client::COMPTOIR)->first();
    }

    public function test_numeros_comoriens(): void
    {
        $this->assertSame('2693312244', MessageService::numero('331 22 44'));
        $this->assertSame('2693312244', MessageService::numero('+269 331 22 44'));
        $this->assertSame('2693312244', MessageService::numero('00269 3312244'));
        $this->assertSame('33612345678', MessageService::numero('+33 6 12 34 56 78'));
        $this->assertNull(MessageService::numero('12'));
        $this->assertNull(MessageService::numero(null));
    }

    public function test_relance_de_facture_avec_les_montants(): void
    {
        $vente = Vente::create(['client_id' => $this->client->id, 'user_id' => $this->admin->id, 'depot_id' => 1,
            'sous_total' => 250000, 'total' => 250000, 'montant_paye' => 100000, 'date_echeance' => today()->addDays(5)]);

        $m = app(MessageService::class)->preparer('relance_facture', $vente->fresh());

        $this->assertStringContainsString($this->client->nom, $m['texte']);
        $this->assertStringContainsString('150 000 KMF', $m['texte']);
        $this->assertStringContainsString('échéance le '.today()->addDays(5)->format('d/m/Y'), $m['texte']);
        $this->assertDoesNotMatchRegularExpression('/:[a-z]+/', $m['texte']);   // toutes les variables remplacées
        $this->assertStringStartsWith('269', $m['telephone']);
    }

    public function test_le_lien_note_le_message_puis_ouvre_whatsapp(): void
    {
        $devis = Devis::where('client_id', $this->client->id)->first()
            ?? Devis::create(['client_id' => $this->client->id, 'user_id' => $this->admin->id, 'objet' => 'Kit 3 kVA',
                'date_devis' => today(), 'valable_jusqu_au' => today()->addMonth(), 'total' => 1781000]);
        $url = app(MessageService::class)->url('devis', $devis);

        $reponse = $this->actingAs($this->admin)->get($url);

        $reponse->assertRedirect();
        $this->assertStringStartsWith('https://wa.me/269', $reponse->headers->get('Location'));
        $message = MessageEnvoye::sole();
        $this->assertSame($devis->client_id, $message->client_id);
        $this->assertSame('devis', $message->modele);
        $this->assertStringContainsString($devis->numero, $message->texte);

        // La fiche client montre l'historique
        $this->withoutVite();
        $this->actingAs($this->admin)->get('/admin/clients/'.$devis->client_id)->assertOk()->assertSee('Messages envoyés')->assertSee('Envoi de la proforma');
    }

    public function test_la_caisse_ne_peut_que_remercier_ou_prevenir(): void
    {
        $this->actingAs($this->caissier)->get(app(MessageService::class)->url('relance_client', $this->client))->assertForbidden();
        $this->assertSame(0, MessageEnvoye::count());
    }

    public function test_sans_numero_pas_de_bouton(): void
    {
        $this->assertNull(app(MessageService::class)->url('relance_client', Client::comptoir()));
    }
}
