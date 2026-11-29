<?php

namespace App\Filament\Resources\ListeScolaires\Pages;

use App\Filament\Resources\ListeScolaires\ListeScolaireResource;
use Filament\Resources\Pages\CreateRecord;

class CreateListeScolaire extends CreateRecord
{
    protected static string $resource = ListeScolaireResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
