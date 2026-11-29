<?php

namespace App\Filament\Resources\Ventes;

use App\Filament\Resources\Ventes\Pages\ListVentes;
use App\Filament\Resources\Ventes\Pages\ViewVente;
use App\Filament\Resources\Ventes\Schemas\VenteInfolist;
use App\Filament\Resources\Ventes\Tables\VentesTable;
use App\Models\Vente;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Historique des ventes (lecture seule : les ventes se créent à la caisse). */
class VenteResource extends Resource
{
    protected static ?string $model = Vente::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Ventes';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'numero';

    public static function canAccess(): bool
    {
        return auth()->user()?->estAdmin() ?? false;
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

    public static function infolist(Schema $schema): Schema
    {
        return VenteInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return VentesTable::configure($table);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['numero'];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVentes::route('/'),
            'view' => ViewVente::route('/{record}'),
        ];
    }
}
