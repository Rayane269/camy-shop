<?php

namespace App\Filament\Resources\Devis;

use App\Filament\Resources\Devis\Pages\CreateDevis;
use App\Filament\Resources\Devis\Pages\EditDevis;
use App\Filament\Resources\Devis\Pages\ListDevis;
use App\Filament\Resources\Devis\Pages\ViewDevis;
use App\Filament\Resources\Devis\Schemas\DevisForm;
use App\Filament\Resources\Devis\Schemas\DevisInfolist;
use App\Filament\Resources\Devis\Tables\DevisTable;
use App\Models\Devis;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class DevisResource extends Resource
{
    protected static ?string $model = Devis::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Ventes';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'proforma';

    protected static ?string $pluralModelLabel = 'proformas';

    protected static ?string $navigationLabel = 'Proformas';

    protected static ?string $slug = 'devis';

    protected static ?string $recordTitleAttribute = 'numero';

    public static function canAccess(): bool
    {
        return auth()->user()?->estAdmin() ?? false;
    }

    /** Un devis facturé est figé. */
    public static function canEdit(Model $record): bool
    {
        return $record->statut->modifiable();
    }

    public static function canDelete(Model $record): bool
    {
        return $record->vente_id === null;
    }

    public static function form(Schema $schema): Schema
    {
        return DevisForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return DevisInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DevisTable::configure($table);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['numero', 'objet'];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDevis::route('/'),
            'create' => CreateDevis::route('/create'),
            'view' => ViewDevis::route('/{record}'),
            'edit' => EditDevis::route('/{record}/edit'),
        ];
    }
}
