<?php

namespace App\Filament\Resources\Produits\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Stock du produit dans chaque dépôt (lecture seule : utiliser les actions de stock). */
class StocksRelationManager extends RelationManager
{
    protected static string $relationship = 'stocks';

    protected static ?string $title = 'Stock par dépôt';

    protected $listeners = ['stock-modifie' => '$refresh'];

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('depot.nom')
            ->paginated(false)
            ->columns([
                TextColumn::make('depot.nom')->label('Dépôt'),
                TextColumn::make('quantite')
                    ->label('Quantité')
                    ->numeric(maxDecimalPlaces: 3)
                    ->badge()
                    ->color(fn ($state) => (float) $state > 0 ? 'success' : 'danger'),
                TextColumn::make('updated_at')->label('Dernier mouvement')->since()->dateTimeTooltip(),
            ]);
    }
}
