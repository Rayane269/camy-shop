<?php

namespace App\Filament\Resources\Produits;

use App\Filament\Resources\Produits\Pages\CreateProduit;
use App\Filament\Resources\Produits\Pages\EditProduit;
use App\Filament\Resources\Produits\Pages\ListProduits;
use App\Filament\Resources\Produits\Pages\ViewProduit;
use App\Filament\Resources\Produits\RelationManagers\ConditionnementsRelationManager;
use App\Filament\Resources\Produits\RelationManagers\MouvementsRelationManager;
use App\Filament\Resources\Produits\RelationManagers\StocksRelationManager;
use App\Filament\Resources\Produits\Schemas\ProduitForm;
use App\Filament\Resources\Produits\Schemas\ProduitInfolist;
use App\Filament\Resources\Produits\Tables\ProduitsTable;
use App\Models\Produit;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class ProduitResource extends Resource
{
    protected static ?string $model = Produit::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Catalogue';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'article';

    protected static ?string $navigationLabel = 'Articles';

    protected static ?string $recordTitleAttribute = 'nom';

    public static function form(Schema $schema): Schema
    {
        return ProduitForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ProduitInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProduitsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ConditionnementsRelationManager::class,
            StocksRelationManager::class,
            MouvementsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProduits::route('/'),
            'create' => CreateProduit::route('/create'),
            'view' => ViewProduit::route('/{record}'),
            'edit' => EditProduit::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['categorie.parent', 'marque'])
            ->avecStockTotal()
            ->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    /** Recherche globale (barre du haut) : nom, référence, code-barre. */
    public static function getGloballySearchableAttributes(): array
    {
        return ['nom', 'reference', 'code_barre', 'isbn', 'auteur'];
    }

    // Tout le monde consulte le catalogue ; seuls admin, gérant et magasinier le modifient.
    public static function canCreate(): bool
    {
        return auth()->user()?->peutGererStock() ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return static::canCreate();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canCreate();
    }
}
