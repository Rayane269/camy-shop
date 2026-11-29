<?php

namespace App\Filament\Resources\Produits\Pages;

use App\Filament\Actions\StockActions;
use App\Filament\Resources\Produits\ProduitResource;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewProduit extends ViewRecord
{
    protected static string $resource = ProduitResource::class;

    protected $listeners = ['stock-modifie' => '$refresh'];

    protected function getHeaderActions(): array
    {
        return [
            StockActions::entree(),
            ActionGroup::make([
                StockActions::inventaire(),
                StockActions::transfert(),
                StockActions::sortie(),
            ])->label('Stock')->button()->color('gray'),
            Action::make('etiquettes')
                ->label('Étiquettes')
                ->icon(Heroicon::OutlinedQrCode)
                ->color('gray')
                ->schema([
                    TextInput::make('n')->label('Nombre d\'étiquettes')->numeric()->minValue(1)->maxValue(500)->required()
                        ->default(fn () => max(1, (int) $this->record->stockTotal())),
                    TextInput::make('decalage')->label('Cases déjà utilisées sur la planche')->numeric()->minValue(0)->maxValue(23)->default(0),
                ])
                ->action(fn (array $data) => $this->js('window.open('.json_encode(route('documents.etiquettes', [
                    'produits' => $this->record->id.':'.(int) $data['n'], 'decalage' => (int) $data['decalage'],
                ])).', "_blank")')),
            EditAction::make(),
        ];
    }
}
