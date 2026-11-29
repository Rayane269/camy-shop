<?php

namespace App\Filament\Resources\MouvementStocks;

use App\Filament\Resources\MouvementStocks\Pages\ListMouvementStocks;
use App\Filament\Resources\MouvementStocks\Tables\MouvementStocksTable;
use App\Models\MouvementStock;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Journal des mouvements : lecture seule, les mouvements se créent via les actions de stock. */
class MouvementStockResource extends Resource
{
    protected static ?string $model = MouvementStock::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsUpDown;

    protected static string|UnitEnum|null $navigationGroup = 'Stock';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'mouvement de stock';

    protected static ?string $pluralModelLabel = 'mouvements de stock';

    protected static ?string $navigationLabel = 'Mouvements';

    protected static ?string $slug = 'mouvements-stock';

    public static function canAccess(): bool
    {
        return auth()->user()?->peutGererStock() ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return MouvementStocksTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMouvementStocks::route('/'),
        ];
    }
}
