<?php

namespace App\Filament\Resources\CompteTresoreries;

use App\Enums\ModePaiement;
use App\Enums\TypeCompte;
use App\Filament\Resources\CompteTresoreries\Pages\ManageCompteTresoreries;
use App\Filament\Support\Operation;
use App\Models\CompteTresorerie;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CompteTresorerieResource extends Resource
{
    protected static ?string $model = CompteTresorerie::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static string|UnitEnum|null $navigationGroup = 'Trésorerie';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'compte';

    protected static ?string $pluralModelLabel = 'comptes';

    protected static ?string $navigationLabel = 'Comptes';

    protected static ?string $slug = 'comptes-tresorerie';

    public static function canAccess(): bool
    {
        return auth()->user()?->estAdmin() ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;   // désactiver plutôt que supprimer (historique)
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nom')->label('Nom')->required()->maxLength(80)->placeholder('Banque BDC, Coffre…'),
            Select::make('type')->label('Type')->options(TypeCompte::class)->required(),
            TextInput::make('numero')->label('N° de compte / n° marchand')->maxLength(80),
            CheckboxList::make('modes')->label('Paiements clients encaissés ici')->options(ModePaiement::options())->columns(3)
                ->helperText('Chaque mode ne doit être coché que sur un seul compte.'),
            TextInput::make('solde_initial')->label('Solde de départ')->numeric()->suffix('KMF')->default(0)
                ->helperText('Ce qu\'il y avait sur le compte le jour où vous commencez à utiliser l\'application.'),
            DatePicker::make('solde_initial_au')->label('Au'),
            TextInput::make('ordre')->label('Ordre d\'affichage')->numeric()->default(0),
            Toggle::make('actif')->label('Actif')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('ordre')
            ->paginated(false)
            ->columns([
                TextColumn::make('nom')->label('Compte')->weight('bold')->description(fn (CompteTresorerie $record) => $record->numero),
                TextColumn::make('type')->label('Type')->badge(),
                TextColumn::make('modes')->label('Encaisse')->badge()->color('gray')
                    ->formatStateUsing(fn ($state) => ModePaiement::tryFrom($state)?->label() ?? $state),
                TextColumn::make('solde_initial')->label('Solde de départ')->alignEnd()->formatStateUsing(fn ($state) => Operation::kmf($state)),
                TextColumn::make('solde')->label('Solde actuel')->alignEnd()->weight('bold')
                    ->state(fn (CompteTresorerie $record) => $record->solde())
                    ->formatStateUsing(fn ($state) => Operation::kmf($state))
                    ->color(fn ($state) => $state < 0 ? 'danger' : null),
                IconColumn::make('actif')->label('Actif')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCompteTresoreries::route('/')];
    }
}
