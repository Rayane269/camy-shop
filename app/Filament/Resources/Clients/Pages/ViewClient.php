<?php

namespace App\Filament\Resources\Clients\Pages;

use App\Filament\Resources\Clients\ClientResource;
use App\Filament\Support\Whatsapp;
use App\Models\Client;
use App\Models\Vente;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewClient extends ViewRecord
{
    protected static string $resource = ClientResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Whatsapp::action('relance_client', 'Relancer (WhatsApp)', fn (Client $record) => Vente::where('client_id', $record->id)->aCredit()->exists()),
            Action::make('releve')
                ->label('Relevé de compte')
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('gray')
                ->visible(fn () => auth()->user()?->estAdmin())
                ->url(fn () => route('documents.releve', $this->record))
                ->openUrlInNewTab(),
            EditAction::make(),
        ];
    }
}
