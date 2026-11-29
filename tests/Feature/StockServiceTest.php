<?php

namespace Tests\Feature;

use App\Enums\TypeMouvement;
use App\Models\Depot;
use App\Models\MouvementStock;
use App\Models\Produit;
use App\Services\StockInsuffisantException;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class StockServiceTest extends TestCase
{
    use RefreshDatabase;

    private StockService $stock;

    private Depot $magasin;

    private Depot $reserve;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = app(StockService::class);
        $this->magasin = Depot::create(['nom' => 'Magasin', 'code' => 'MAG', 'principal' => true]);
        $this->reserve = Depot::create(['nom' => 'Réserve', 'code' => 'RES']);
    }

    public function test_une_entree_augmente_le_stock_et_journalise(): void
    {
        $p = Produit::factory()->create();

        $this->stock->mouvement($p, $this->magasin, TypeMouvement::Entree, 10, 5000, 'BL-001');

        $this->assertSame(10.0, $p->stockDans($this->magasin));
        $this->assertDatabaseHas('mouvements_stock', [
            'produit_id' => $p->id, 'type' => 'entree', 'quantite' => 10, 'stock_apres' => 10, 'motif' => 'BL-001',
        ]);
    }

    public function test_le_cump_est_recalcule_a_chaque_entree(): void
    {
        $p = Produit::factory()->create();

        $this->stock->mouvement($p, $this->magasin, TypeMouvement::Entree, 10, 1000);
        $this->stock->mouvement($p, $this->reserve, TypeMouvement::Entree, 30, 2000);

        // (10 × 1000 + 30 × 2000) / 40 = 1750
        $this->assertEquals(1750, (float) $p->fresh()->prix_achat);
    }

    public function test_une_sortie_ne_peut_pas_rendre_le_stock_negatif(): void
    {
        $p = Produit::factory()->create();
        $this->stock->mouvement($p, $this->magasin, TypeMouvement::Entree, 3, 1000);

        $this->expectException(StockInsuffisantException::class);
        $this->stock->mouvement($p, $this->magasin, TypeMouvement::Vente, 4);
    }

    public function test_le_stock_est_separe_par_depot(): void
    {
        $p = Produit::factory()->create();
        $this->stock->mouvement($p, $this->reserve, TypeMouvement::Entree, 5, 1000);

        $this->expectException(StockInsuffisantException::class);
        $this->stock->mouvement($p, $this->magasin, TypeMouvement::Vente, 1);
    }

    public function test_transfert_entre_depots(): void
    {
        $p = Produit::factory()->create();
        $this->stock->mouvement($p, $this->reserve, TypeMouvement::Entree, 8, 1000);

        $this->stock->transferer($p, $this->reserve, $this->magasin, 3);

        $this->assertSame(5.0, $p->stockDans($this->reserve));
        $this->assertSame(3.0, $p->stockDans($this->magasin));
        $this->assertSame(8.0, $p->stockTotal());
        // Un transfert ne change pas le coût moyen
        $this->assertEquals(1000, (float) $p->fresh()->prix_achat);
    }

    public function test_inventaire_enregistre_l_ecart(): void
    {
        $p = Produit::factory()->create();
        $this->stock->mouvement($p, $this->magasin, TypeMouvement::Entree, 10, 1000);

        $mvt = $this->stock->inventorier($p, $this->magasin, 7, 'Comptage mensuel');

        $this->assertSame(TypeMouvement::AjustementMoins, $mvt->type);
        $this->assertEquals(-3, (float) $mvt->quantite);
        $this->assertSame(7.0, $p->stockDans($this->magasin));
        $this->assertNull($this->stock->inventorier($p, $this->magasin, 7));
    }

    public function test_les_produits_au_metre_acceptent_les_decimales(): void
    {
        $cable = Produit::factory()->auMetre()->create();
        $this->stock->mouvement($cable, $this->magasin, TypeMouvement::Entree, 100, 300);
        $this->stock->mouvement($cable, $this->magasin, TypeMouvement::Vente, 12.5);

        $this->assertSame(87.5, $cable->stockDans($this->magasin));
    }

    public function test_les_produits_a_la_piece_refusent_les_decimales(): void
    {
        $p = Produit::factory()->create();

        $this->expectException(InvalidArgumentException::class);
        $this->stock->mouvement($p, $this->magasin, TypeMouvement::Entree, 1.5, 1000);
    }

    public function test_une_entree_exige_un_cout(): void
    {
        $p = Produit::factory()->create();

        $this->expectException(InvalidArgumentException::class);
        $this->stock->mouvement($p, $this->magasin, TypeMouvement::Entree, 1);
    }

    public function test_alerte_de_stock(): void
    {
        $bas = Produit::factory()->create(['seuil_alerte' => 5]);
        $ok = Produit::factory()->create(['seuil_alerte' => 5]);
        $sansSeuil = Produit::factory()->create(['seuil_alerte' => 0]);
        $this->stock->mouvement($bas, $this->magasin, TypeMouvement::Entree, 5, 100);
        $this->stock->mouvement($ok, $this->magasin, TypeMouvement::Entree, 6, 100);

        $ids = Produit::enAlerte()->pluck('id');

        $this->assertTrue($ids->contains($bas->id));
        $this->assertFalse($ids->contains($ok->id));
        $this->assertFalse($ids->contains($sansSeuil->id));
    }

    public function test_un_mouvement_echoue_ne_laisse_aucune_trace(): void
    {
        $p = Produit::factory()->create();

        try {
            $this->stock->mouvement($p, $this->magasin, TypeMouvement::Vente, 1);
        } catch (StockInsuffisantException) {
        }

        $this->assertSame(0, MouvementStock::count());
        $this->assertSame(0.0, $p->stockTotal());
    }
}
