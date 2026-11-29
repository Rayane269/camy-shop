<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Resources\Categories\Pages\ManageCategories;
use App\Models\Categorie;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CategorieResource extends Resource
{
    protected static ?string $model = Categorie::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolder;

    protected static string|UnitEnum|null $navigationGroup = 'Catalogue';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'catégorie';

    public static function canAccess(): bool
    {
        return auth()->user()?->peutGererStock() ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nom')->required(),
            Select::make('parent_id')
                ->label('Catégorie parente')
                ->helperText('Laisser vide pour une catégorie principale')
                ->relationship('parent', 'nom', fn (Builder $query) => $query->whereNull('parent_id'))
                ->searchable()
                ->preload(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('parent')->withCount('produits'))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw('COALESCE(parent_id, id), parent_id IS NOT NULL, nom'))
            ->columns([
                TextColumn::make('nom')
                    ->searchable()
                    ->formatStateUsing(fn (Categorie $record) => $record->parent_id ? '↳ '.$record->nom : $record->nom)
                    ->weight(fn (Categorie $record) => $record->parent_id ? null : 'bold'),
                TextColumn::make('parent.nom')->label('Parente')->placeholder('—'),
                TextColumn::make('produits_count')->label('Produits'),
            ])
            ->filters([
                SelectFilter::make('parent_id')->label('Catégorie parente')
                    ->relationship('parent', 'nom', fn (Builder $query) => $query->whereNull('parent_id')),
            ])
            ->paginated([25, 50, 100])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCategories::route('/')];
    }
}
