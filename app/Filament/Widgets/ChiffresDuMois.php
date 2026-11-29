<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Rapports;
use App\Filament\Resources\OperationTresoreries\OperationTresorerieResource;
use App\Filament\Support\Operation;
use App\Models\CompteTresorerie;
use App\Services\RapportService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Ventes du jour et du mois, marge et argent disponible (direction uniquement). */
class ChiffresDuMois extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return auth()->user()?->estAdmin() ?? false;
    }

    protected function getStats(): array
    {
        $service = app(RapportService::class);
        $jour = $service->calculer(today(), today());
        $mois = $service->calculer(today()->startOfMonth(), today());
        $dispo = CompteTresorerie::actifs()->get()->sum(fn (CompteTresorerie $c) => $c->solde());

        return [
            Stat::make('Ventes aujourd\'hui', Operation::kmf($jour['chiffre_affaires']))
                ->description($jour['nb_ventes'].' vente(s) · marge '.Operation::kmf($jour['marge']))
                ->icon('heroicon-o-shopping-cart')
                ->url(Rapports::getUrl(['periode' => 'jour'])),
            Stat::make('Ventes du mois', Operation::kmf($mois['chiffre_affaires']))
                ->description('Marge '.Operation::kmf($mois['marge']).' · dépenses '.Operation::kmf($mois['total_depenses']))
                ->icon('heroicon-o-chart-bar')
                ->url(Rapports::getUrl(['periode' => 'mois'])),
            Stat::make('Résultat du mois', Operation::kmf($mois['resultat']))
                ->color($mois['resultat'] >= 0 ? 'success' : 'danger')
                ->icon('heroicon-o-scale')
                ->url(Rapports::getUrl(['periode' => 'mois'])),
            Stat::make('Argent disponible', Operation::kmf($dispo))
                ->description('Caisse, banque et mobile money')
                ->icon('heroicon-o-banknotes')
                ->url(OperationTresorerieResource::getUrl()),
        ];
    }
}
