<?php

namespace Tests\Feature;

use App\Enums\CategorieOperation;
use App\Enums\Role;
use App\Enums\StatutPresence;
use App\Filament\Pages\Presences;
use App\Models\CompteTresorerie;
use App\Models\Employe;
use App\Models\OperationTresorerie;
use App\Models\Pointage;
use App\Models\User;
use App\Services\CaisseException;
use App\Services\PersonnelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class PersonnelTest extends TestCase
{
    use RefreshDatabase;

    private PersonnelService $service;

    private User $admin;

    private User $vendeur;

    private Employe $employe;   // 130 000 KMF / mois → 5 000 KMF la journée (26 jours)

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(PersonnelService::class);
        $this->admin = User::factory()->create(['role' => Role::Admin]);
        $this->vendeur = User::factory()->create(['role' => Role::Caissier]);
        $this->employe = Employe::create(['nom' => 'Ahmed Said', 'poste' => 'Vendeur', 'user_id' => $this->vendeur->id, 'salaire_base' => 130000]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_pointage_automatique_a_la_premiere_visite_du_jour(): void
    {
        Carbon::setTestNow(today()->setTime(8, 40));
        $this->withoutVite();

        $this->actingAs($this->vendeur)->get('/');
        $this->actingAs($this->vendeur)->get('/');   // une seule fois par jour

        $p = Pointage::sole();
        $this->assertSame(StatutPresence::Retard, $p->statut);   // après 8 h 15
        $this->assertSame('08:40', substr($p->arrivee, 0, 5));
        $this->assertTrue($p->estAutomatique());

        // Le patron (sans fiche employé) n'est pas pointé
        $this->actingAs($this->admin)->get('/admin');
        $this->assertSame(1, Pointage::count());
    }

    public function test_paie_avec_absences_prime_et_avance(): void
    {
        $mois = today()->format('Y-m');
        $caisse = CompteTresorerie::caisse();
        $debut = today()->startOfMonth();

        $this->service->pointer($this->employe, $debut, StatutPresence::Absent, $this->admin);
        $this->service->pointer($this->employe, $debut->copy()->addDay(), StatutPresence::DemiJournee, $this->admin);
        $this->service->pointer($this->employe, $debut->copy()->addDays(2), StatutPresence::Malade, $this->admin, 'certificat');
        $this->service->avance($this->employe, 20000, $caisse, $this->admin, $debut, 'Loyer');

        $this->service->preparerMois($mois, $this->admin);
        $paie = $this->service->calculer($this->employe, $mois, $this->admin, primes: 10000, motifPrimes: 'Objectif ventes');

        $this->assertEquals(1.5, (float) $paie->jours_absence);       // maladie payée
        $this->assertEquals(7500, (float) $paie->retenue_absences);
        $this->assertEquals(20000, (float) $paie->avances);
        $this->assertEquals(130000 - 7500 + 10000 - 20000, (float) $paie->net);

        $this->service->payer($paie, $caisse, $this->admin);

        $this->assertTrue($paie->fresh()->estPayee());
        $this->assertEquals(0, $this->employe->avancesEnCours());
        // Charges salariales du mois = avance + net versé = salaire dû
        $this->assertEquals(-132500, (float) OperationTresorerie::where('categorie', CategorieOperation::Salaires)->sum('montant'));

        // Mois payé : figé
        $this->expectException(CaisseException::class);
        $this->service->pointer($this->employe, $debut->copy()->addDays(3), StatutPresence::Absent, $this->admin);
    }

    public function test_on_ne_paie_pas_deux_fois_ni_un_salaire_negatif(): void
    {
        $mois = today()->format('Y-m');
        $caisse = CompteTresorerie::caisse();
        $this->service->avance($this->employe, 150000, $caisse, $this->admin);
        $paie = $this->service->calculer($this->employe, $mois, $this->admin);

        try {
            $this->service->payer($paie, $caisse, $this->admin);
            $this->fail('Salaire négatif accepté');
        } catch (CaisseException $e) {
            $this->assertStringContainsString('avances dépassent', $e->getMessage());
        }

        $paie = $this->service->calculer($this->employe, $mois, $this->admin, primes: 20000);
        $this->service->payer($paie, $caisse, $this->admin);
        $this->expectException(CaisseException::class);
        $this->service->payer($paie->fresh(), $caisse, $this->admin);
    }

    public function test_tous_presents_ne_touche_pas_aux_pointages_existants(): void
    {
        $autre = Employe::create(['nom' => 'Gardien', 'salaire_base' => 60000]);
        $this->service->pointer($this->employe, today(), StatutPresence::Conge, $this->admin);

        $this->assertSame(1, $this->service->tousPresents(today(), $this->admin));
        $this->assertSame(StatutPresence::Present, $autre->pointages()->sole()->statut);
        $this->assertSame(StatutPresence::Conge, $this->employe->pointages()->sole()->statut);
    }

    public function test_ecrans_personnel(): void
    {
        $this->withoutVite();
        $mois = today()->format('Y-m');
        $this->service->avance($this->employe, 15000, CompteTresorerie::caisse(), $this->admin, motif: 'Médicaments');
        $paie = $this->service->calculer($this->employe, $mois, $this->admin);

        $this->actingAs($this->admin)->get('/admin/employes')->assertOk()->assertSee('Ahmed Said')->assertSee('15 000 KMF');
        $this->actingAs($this->admin)->get('/admin/employes/'.$this->employe->id)->assertOk()->assertSee('Avance sur salaire');
        $this->actingAs($this->admin)->get('/admin/presences')->assertOk()->assertSee('Ahmed Said');
        $this->actingAs($this->admin)->get('/admin/salaires?mois='.$mois)->assertOk()->assertSee('115 000 KMF');
        $this->actingAs($this->admin)->get(route('documents.fiche-paie', $paie))->assertOk()
            ->assertSee('Fiche de paie')->assertSee('Médicaments')->assertSee('115 000');

        Livewire::actingAs($this->admin)->test(Presences::class)
            ->call('pointer', $this->employe->id, 'absent');
        $this->assertSame(StatutPresence::Absent, $this->employe->pointages()->sole()->statut);
    }
}
