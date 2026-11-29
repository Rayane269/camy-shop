<?php

namespace App\Filament\Resources\Devis\Pages;

use App\Enums\StatutDevis;
use App\Filament\Resources\Devis\DevisResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDevis extends CreateRecord
{
    protected static string $resource = DevisResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + ['user_id' => auth()->id(), 'statut' => StatutDevis::Brouillon];
    }

    protected function afterCreate(): void
    {
        $this->record->recalculer();
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
