<?php

namespace App\Filament\Resources\ListeScolaires\Pages;

use App\Filament\Resources\ListeScolaires\ListeScolaireResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListListeScolaires extends ListRecords
{
    protected static string $resource = ListeScolaireResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nouvelle liste')];
    }
}
