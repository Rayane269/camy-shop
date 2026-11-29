<?php

namespace App\Filament\Resources\CompteTresoreries\Pages;

use App\Filament\Resources\CompteTresoreries\CompteTresorerieResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCompteTresoreries extends ManageRecords
{
    protected static string $resource = CompteTresorerieResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouveau compte')];
    }
}
