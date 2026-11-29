<?php

namespace App\Filament\Resources\CommandeAchats\Pages;

use App\Enums\StatutCommandeAchat;
use App\Filament\Resources\CommandeAchats\CommandeAchatResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCommandeAchat extends CreateRecord
{
    protected static string $resource = CommandeAchatResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + ['user_id' => auth()->id(), 'statut' => StatutCommandeAchat::Brouillon];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
