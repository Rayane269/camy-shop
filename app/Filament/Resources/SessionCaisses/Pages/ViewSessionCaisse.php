<?php

namespace App\Filament\Resources\SessionCaisses\Pages;

use App\Filament\Resources\SessionCaisses\SessionCaisseResource;
use App\Filament\Resources\Ventes\VenteResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewSessionCaisse extends ViewRecord
{
    protected static string $resource = SessionCaisseResource::class;

    public function getTitle(): string
    {
        return 'Session de caisse n° '.$this->record->id;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('rapport')
                ->label('Imprimer le rapport')
                ->icon(Heroicon::OutlinedPrinter)
                ->url(fn () => route('caisse.rapport', $this->record))
                ->openUrlInNewTab(),
            Action::make('ventes')
                ->label('Voir les ventes')
                ->color('gray')
                ->url(fn () => VenteResource::getUrl('index', [
                    'filters' => ['user_id' => ['value' => $this->record->user_id], 'periode' => ['du' => $this->record->ouverte_le->toDateString()]],
                ])),
        ];
    }
}
