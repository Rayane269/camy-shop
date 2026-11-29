<?php

namespace App\Filament\Resources\Produits\Tables;

use App\Enums\TypeProduit;
use App\Enums\Unite;
use App\Models\Categorie;
use App\Models\Produit;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ProduitsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('nom')
            ->columns([
                ImageColumn::make('image')
                    ->label('')
                    ->disk('public')
                    ->circular()
                    ->toggleable(),
                TextColumn::make('reference')
                    ->label('Réf.')
                    ->searchable()
                    ->sortable()
                    ->copyable(),
                TextColumn::make('nom')
                    ->searchable(['nom', 'auteur', 'editeur'])
                    ->sortable()
                    ->wrap()
                    ->description(fn (Produit $p) => $p->sous_titre ?? $p->marque?->nom),
                TextColumn::make('type')
                    ->label('Famille')
                    ->badge()
                    ->toggleable(),
                TextColumn::make('code_barre')
                    ->label('Code-barre / ISBN')
                    ->state(fn (Produit $p) => $p->code_barre ?? $p->isbn)
                    ->searchable(['code_barre', 'isbn'])
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('niveau')
                    ->label('Niveau')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('categorie.nom')
                    ->label('Catégorie')
                    ->badge()
                    ->color('gray')
                    ->toggleable(),
                TextColumn::make('prix_vente')
                    ->label('Prix détail')
                    ->numeric(0)
                    ->suffix(' KMF')
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('prix_gros')
                    ->label('Prix gros')
                    ->numeric(0)
                    ->suffix(' KMF')
                    ->placeholder('—')
                    ->alignEnd()
                    ->toggleable(),
                TextColumn::make('prix_achat')
                    ->label('Prix achat')
                    ->numeric(0)
                    ->suffix(' KMF')
                    ->sortable()
                    ->alignEnd()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('marge')
                    ->label('Marge')
                    ->suffix(' %')
                    ->alignEnd()
                    ->color(fn ($state) => $state === null ? 'gray' : ($state < 15 ? 'danger' : 'success'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('stock_total')
                    ->label('Stock')
                    ->numeric(maxDecimalPlaces: 3)
                    ->sortable()
                    ->alignEnd()
                    ->badge()
                    ->color(fn (Produit $p) => match (true) {
                        (float) $p->stock_total <= 0 => 'danger',
                        (float) $p->stock_total <= (float) $p->seuil_alerte => 'warning',
                        default => 'success',
                    })
                    ->suffix(fn (Produit $p) => $p->unite === Unite::Metre ? ' m' : ''),
                IconColumn::make('actif')
                    ->boolean()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Famille')
                    ->options(TypeProduit::class),
                SelectFilter::make('niveau')
                    ->label('Niveau')
                    ->options(fn () => Produit::whereNotNull('niveau')->distinct()->orderBy('niveau')->pluck('niveau', 'niveau')->all()),
                SelectFilter::make('categorie_id')
                    ->label('Catégorie')
                    ->multiple()
                    ->options(fn () => Categorie::with('parent')->get()
                        ->sortBy('nom_complet')
                        ->mapWithKeys(fn (Categorie $c) => [$c->id => $c->nom_complet]))
                    // Sélectionner « Fournitures » inclut aussi ses sous-catégories
                    ->query(function (Builder $query, array $data) {
                        if (empty($data['values'])) {
                            return;
                        }
                        $ids = Categorie::whereIn('id', $data['values'])
                            ->orWhereIn('parent_id', $data['values'])
                            ->pluck('id');
                        $query->whereIn('categorie_id', $ids);
                    }),
                SelectFilter::make('marque_id')
                    ->label('Marque')
                    ->relationship('marque', 'nom')
                    ->searchable()
                    ->preload(),
                Filter::make('en_alerte')
                    ->label('Stock bas ou en rupture')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->enAlerte()),
                TernaryFilter::make('actif')
                    ->default(true),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make()->iconButton(),
                EditAction::make()->iconButton(),
            ])
            ->toolbarActions([
                BulkAction::make('etiquettes')
                    ->label('Imprimer les étiquettes')
                    ->icon(Heroicon::OutlinedQrCode)
                    ->color('gray')
                    ->schema([
                        TextInput::make('n')->label('Étiquettes par article')->numeric()->minValue(1)->maxValue(500)->default(1)->required(),
                    ])
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records, array $data, $livewire) => $livewire->js('window.open('.json_encode(route('documents.etiquettes', [
                        'produits' => $records->pluck('id')->implode(','), 'n' => (int) $data['n'],
                    ])).', "_blank")')),
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ]);
    }
}
