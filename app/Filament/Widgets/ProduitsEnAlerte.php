<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Produits\ProduitResource;
use App\Models\Produit;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class ProduitsEnAlerte extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Produits à réapprovisionner';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Produit::query()->enAlerte()->avecStockTotal()->with('categorie'))
            ->defaultSort('stock_total')
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->emptyStateHeading('Aucun produit en alerte')
            ->emptyStateIcon('heroicon-o-check-circle')
            ->recordUrl(fn (Produit $p) => ProduitResource::getUrl('view', ['record' => $p]))
            ->columns([
                TextColumn::make('reference')->label('Réf.'),
                TextColumn::make('nom'),
                TextColumn::make('categorie.nom')->label('Catégorie')->badge()->color('gray'),
                TextColumn::make('stock_total')
                    ->label('Stock')
                    ->numeric(maxDecimalPlaces: 3)
                    ->badge()
                    ->color(fn ($state) => (float) $state <= 0 ? 'danger' : 'warning')
                    ->sortable(),
                TextColumn::make('seuil_alerte')->label('Seuil')->numeric(maxDecimalPlaces: 3),
            ]);
    }
}
