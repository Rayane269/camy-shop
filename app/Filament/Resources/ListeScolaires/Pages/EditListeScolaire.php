<?php

namespace App\Filament\Resources\ListeScolaires\Pages;

use App\Filament\Resources\ListeScolaires\ListeScolaireResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditListeScolaire extends EditRecord
{
    protected static string $resource = ListeScolaireResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make(), DeleteAction::make()];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
