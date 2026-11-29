<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Produits\ProduitResource;
use App\Models\MouvementStock;
use App\Models\Produit;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;

class StockStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $valeurAchat = (float) DB::table('stocks')
            ->join('produits', 'produits.id', '=', 'stocks.produit_id')
            ->whereNull('produits.deleted_at')
            ->where('stocks.quantite', '>', 0)
            ->sum(DB::raw('stocks.quantite * produits.prix_achat'));

        $valeurVente = (float) DB::table('stocks')
            ->join('produits', 'produits.id', '=', 'stocks.produit_id')
            ->whereNull('produits.deleted_at')
            ->where('stocks.quantite', '>', 0)
            ->sum(DB::raw('stocks.quantite * produits.prix_vente'));

        $enAlerte = Produit::enAlerte()->count();
        $mouvementsJour = MouvementStock::whereDate('created_at', today())->count();
        $kmf = fn (float $v) => Number::format($v, 0, locale: 'fr').' KMF';

        $stats = [
            Stat::make('Produits actifs', Produit::where('actif', true)->count())
                ->icon('heroicon-o-cube'),
            Stat::make('Produits à réapprovisionner', $enAlerte)
                ->description($enAlerte ? 'Stock au niveau ou sous le seuil' : 'Tout est en stock')
                ->color($enAlerte ? 'danger' : 'success')
                ->icon('heroicon-o-exclamation-triangle')
                ->url(ProduitResource::getUrl('index', ['filters' => ['en_alerte' => ['isActive' => true]]])),
            Stat::make('Mouvements aujourd\'hui', $mouvementsJour)
                ->icon('heroicon-o-arrows-up-down'),
        ];

        // Les montants (coûts, marges) sont réservés à la direction
        if (auth()->user()?->estAdmin()) {
            array_splice($stats, 1, 0, [
                Stat::make('Valeur du stock (achat)', $kmf($valeurAchat))
                    ->description('Valeur à la vente : '.$kmf($valeurVente))
                    ->icon('heroicon-o-banknotes'),
            ]);
        }

        return $stats;
    }
}
