<?php

namespace App\Filament\Resources\Ventes\Pages;

use App\Filament\Resources\Ventes\VenteResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListVentes extends ListRecords
{
    protected static string $resource = VenteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('caisse')
                ->label('Espace caisse')
                ->icon(Heroicon::OutlinedShoppingCart)
                ->url(route('caisse.accueil')),
        ];
    }
}
