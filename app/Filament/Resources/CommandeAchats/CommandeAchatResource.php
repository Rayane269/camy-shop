<?php

namespace App\Filament\Resources\CommandeAchats;

use App\Enums\StatutCommandeAchat;
use App\Filament\Resources\CommandeAchats\Pages\CreateCommandeAchat;
use App\Filament\Resources\CommandeAchats\Pages\EditCommandeAchat;
use App\Filament\Resources\CommandeAchats\Pages\ListCommandeAchats;
use App\Filament\Resources\CommandeAchats\Pages\ViewCommandeAchat;
use App\Filament\Resources\CommandeAchats\Schemas\CommandeAchatForm;
use App\Filament\Resources\CommandeAchats\Schemas\CommandeAchatInfolist;
use App\Filament\Resources\CommandeAchats\Tables\CommandeAchatsTable;
use App\Models\CommandeAchat;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CommandeAchatResource extends Resource
{
    protected static ?string $model = CommandeAchat::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Achats';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'commande fournisseur';

    protected static ?string $pluralModelLabel = 'commandes fournisseurs';

    protected static ?string $navigationLabel = 'Commandes fournisseurs';

    protected static ?string $slug = 'commandes-fournisseurs';

    protected static ?string $recordTitleAttribute = 'numero';

    public static function canAccess(): bool
    {
        return auth()->user()?->peutGererStock() ?? false;
    }

    /** Les lignes ne se modifient plus après réception ; les frais restent ajustables jusqu'à la fin. */
    public static function canEdit(Model $record): bool
    {
        return ! in_array($record->statut, [StatutCommandeAchat::Recue, StatutCommandeAchat::Annulee]);
    }

    public static function canDelete(Model $record): bool
    {
        return $record->statut === StatutCommandeAchat::Brouillon;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = CommandeAchat::whereIn('statut', [StatutCommandeAchat::Commandee, StatutCommandeAchat::Partielle])->count();

        return $n ?: null;
    }

    public static function form(Schema $schema): Schema
    {
        return CommandeAchatForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CommandeAchatInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CommandeAchatsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCommandeAchats::route('/'),
            'create' => CreateCommandeAchat::route('/create'),
            'view' => ViewCommandeAchat::route('/{record}'),
            'edit' => EditCommandeAchat::route('/{record}/edit'),
        ];
    }
}
