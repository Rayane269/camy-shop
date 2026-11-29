<?php

namespace App\Filament\Widgets;

use App\Enums\TypeCompte;
use App\Filament\Support\Operation;
use App\Models\CompteTresorerie;
use App\Models\OperationTresorerie;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Solde de chaque compte + total disponible. */
class SoldesTresorerie extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected function getColumns(): int
    {
        $n = CompteTresorerie::actifs()->count() + 1;

        return $n === 4 ? 4 : min(3, $n);
    }

    protected function getStats(): array
    {
        $comptes = CompteTresorerie::actifs()->get();
        $mois = OperationTresorerie::whereDate('date_operation', '>=', today()->startOfMonth());

        $stats = $comptes->map(fn (CompteTresorerie $c) => Stat::make($c->nom, Operation::kmf($c->solde()))
            ->icon(match ($c->type) {
                TypeCompte::Especes => 'heroicon-o-banknotes',
                TypeCompte::Banque => 'heroicon-o-building-library',
                TypeCompte::MobileMoney => 'heroicon-o-device-phone-mobile',
            })
            ->color($c->solde() < 0 ? 'danger' : null)
            ->description($c->solde() < 0 ? 'Solde négatif : vérifiez le solde de départ' : null))->all();

        $entrees = (float) (clone $mois)->where('montant', '>', 0)->whereNot('categorie', 'transfert')->sum('montant');
        $sorties = (float) (clone $mois)->where('montant', '<', 0)->whereNot('categorie', 'transfert')->sum('montant');

        $stats[] = Stat::make('Disponible total', Operation::kmf($comptes->sum(fn (CompteTresorerie $c) => $c->solde())))
            ->description('Ce mois : '.Operation::kmf($entrees, true).' / '.Operation::kmf($sorties))
            ->color('primary');

        return $stats;
    }
}
