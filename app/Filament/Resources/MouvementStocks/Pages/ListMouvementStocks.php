<?php

namespace App\Filament\Resources\MouvementStocks\Pages;

use App\Filament\Actions\StockActions;
use App\Filament\Resources\MouvementStocks\MouvementStockResource;
use Filament\Resources\Pages\ListRecords;

class ListMouvementStocks extends ListRecords
{
    protected static string $resource = MouvementStockResource::class;

    protected function getHeaderActions(): array
    {
        return StockActions::toutes(choisirProduit: true);
    }
}
