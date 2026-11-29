<?php

namespace App\Filament\Resources\Depots\Pages;

use App\Filament\Resources\Depots\DepotResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDepots extends ManageRecords
{
    protected static string $resource = DepotResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
