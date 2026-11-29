<?php

namespace App\Filament\Resources\SessionCaisses;

use App\Filament\Resources\SessionCaisses\Pages\ListSessionCaisses;
use App\Filament\Resources\SessionCaisses\Pages\ViewSessionCaisse;
use App\Filament\Resources\SessionCaisses\Schemas\SessionCaisseInfolist;
use App\Filament\Resources\SessionCaisses\Tables\SessionCaissesTable;
use App\Models\SessionCaisse;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Sessions de caisse (ouvertures / clôtures) et leurs rapports. */
class SessionCaisseResource extends Resource
{
    protected static ?string $model = SessionCaisse::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|UnitEnum|null $navigationGroup = 'Ventes';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'session de caisse';

    protected static ?string $pluralModelLabel = 'sessions de caisse';

    protected static ?string $navigationLabel = 'Sessions de caisse';

    protected static ?string $slug = 'sessions-caisse';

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

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['user', 'depot'])->withCount('ventes')->withSum('ventes', 'total');
    }

    public static function infolist(Schema $schema): Schema
    {
        return SessionCaisseInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SessionCaissesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSessionCaisses::route('/'),
            'view' => ViewSessionCaisse::route('/{record}'),
        ];
    }
}
