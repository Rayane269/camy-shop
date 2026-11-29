<?php

namespace App\Filament\Resources\MouvementStocks\Tables;

use App\Enums\TypeMouvement;
use App\Filament\Resources\Produits\ProduitResource;
use App\Models\MouvementStock;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MouvementStocksTable
{
    public static function configure(Table $table, bool $afficherProduit = true): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['produit', 'depot', 'user']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('produit.nom')
                    ->label('Produit')
                    ->description(fn (MouvementStock $m) => $m->produit?->reference)
                    ->searchable(['nom', 'reference'])
                    ->url(fn (MouvementStock $m) => $m->produit ? ProduitResource::getUrl('view', ['record' => $m->produit]) : null)
                    ->wrap()
                    ->visible($afficherProduit),
                TextColumn::make('type')
                    ->badge(),
                TextColumn::make('depot.nom')
                    ->label('Dépôt'),
                TextColumn::make('quantite')
                    ->label('Quantité')
                    ->numeric(maxDecimalPlaces: 3)
                    ->formatStateUsing(fn ($state) => ((float) $state > 0 ? '+' : '').rtrim(rtrim(number_format((float) $state, 3, ',', ' '), '0'), ','))
                    ->color(fn ($state) => (float) $state > 0 ? 'success' : 'danger')
                    ->weight('bold')
                    ->alignEnd(),
                TextColumn::make('stock_apres')
                    ->label('Stock après')
                    ->numeric(maxDecimalPlaces: 3)
                    ->alignEnd(),
                TextColumn::make('cout_unitaire')
                    ->label('Coût unit.')
                    ->numeric(0)
                    ->suffix(' KMF')
                    ->alignEnd()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('motif')
                    ->placeholder('—')
                    ->wrap()
                    ->searchable(),
                TextColumn::make('user.name')
                    ->label('Par')
                    ->placeholder('Système'),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->options(TypeMouvement::class)
                    ->multiple(),
                SelectFilter::make('depot_id')
                    ->label('Dépôt')
                    ->relationship('depot', 'nom'),
                Filter::make('periode')
                    ->schema([
                        DatePicker::make('du')->label('Du'),
                        DatePicker::make('au')->label('Au'),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['du'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['au'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }
}
