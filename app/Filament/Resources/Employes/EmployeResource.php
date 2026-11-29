<?php

namespace App\Filament\Resources\Employes;

use App\Filament\Resources\Employes\Pages\ListEmployes;
use App\Filament\Resources\Employes\Pages\ViewEmploye;
use App\Filament\Support\Operation;
use App\Models\Employe;
use App\Models\Pointage;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class EmployeResource extends Resource
{
    protected static ?string $model = Employe::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = 'Personnel';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'employé';

    protected static ?string $pluralModelLabel = 'employés';

    protected static ?string $recordTitleAttribute = 'nom';

    public static function canAccess(): bool
    {
        return auth()->user()?->estAdmin() ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;   // décocher « actif » à son départ (l'historique de paie reste)
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nom')->label('Nom complet')->required()->maxLength(120),
            TextInput::make('poste')->label('Poste')->placeholder('Vendeur, caissier, magasinier, coursier, gardien…')->maxLength(80),
            TextInput::make('telephone')->label('Téléphone')->tel()->maxLength(30),
            Select::make('user_id')->label('Compte dans l\'application')
                ->options(fn (?Employe $record) => User::query()
                    ->whereDoesntHave('employe', fn ($query) => $query->when($record, fn ($query) => $query->whereKeyNot($record->id)))
                    ->orderBy('name')->pluck('name', 'id'))
                ->searchable()
                ->helperText('Sa première connexion de la journée pointe son arrivée automatiquement.'),
            TextInput::make('salaire_base')->label('Salaire mensuel')->numeric()->minValue(0)->suffix('KMF')->required(),
            DatePicker::make('date_embauche')->label('Date d\'embauche'),
            Textarea::make('notes')->label('Notes')->rows(2)->columnSpanFull(),
            Toggle::make('actif')->label('Fait partie du personnel')->default(true),
        ])->columns(2);
    }

    public static function infolist(Schema $schema): Schema
    {
        $kmf = fn ($state) => Operation::kmf($state);

        return $schema->components([
            Section::make('Fiche')->columns(3)->columnSpanFull()->schema([
                TextEntry::make('poste')->placeholder('—'),
                TextEntry::make('telephone')->label('Téléphone')->placeholder('—'),
                TextEntry::make('user.name')->label('Compte')->placeholder('Aucun'),
                TextEntry::make('salaire_base')->label('Salaire mensuel')->formatStateUsing($kmf)->weight('bold'),
                TextEntry::make('date_embauche')->label('Embauché le')->date('d/m/Y')->placeholder('—'),
                TextEntry::make('avances_en_cours')->label('Avances à retenir')
                    ->state(fn (Employe $record) => $record->avancesEnCours())->formatStateUsing($kmf)
                    ->color(fn ($state) => $state > 0 ? 'warning' : null),
            ]),
            Section::make('Présences du mois')->columnSpanFull()->schema([
                RepeatableEntry::make('pointages_mois')->hiddenLabel()
                    ->state(fn (Employe $record) => $record->pointages()->whereDate('date', '>=', today()->startOfMonth())->orderByDesc('date')->get())
                    ->table([TableColumn::make('Date'), TableColumn::make('Statut'), TableColumn::make('Arrivée'), TableColumn::make('Note')])
                    ->schema([
                        TextEntry::make('date')->date('D d/m'),
                        TextEntry::make('statut')->badge(),
                        TextEntry::make('arrivee')->formatStateUsing(fn ($state) => $state ? substr($state, 0, 5) : '—'),
                        TextEntry::make('note')->placeholder('—'),
                    ])
                    ->placeholder('Aucun pointage ce mois-ci.'),
            ]),
            Section::make('Salaires')->columnSpanFull()->schema([
                RepeatableEntry::make('paies')->hiddenLabel()
                    ->state(fn (Employe $record) => $record->paies()->orderByDesc('mois')->limit(12)->get())
                    ->table([TableColumn::make('Mois'), TableColumn::make('Absences'), TableColumn::make('Primes'), TableColumn::make('Avances'), TableColumn::make('Net'), TableColumn::make('Statut')])
                    ->schema([
                        TextEntry::make('mois')->formatStateUsing(fn ($state, $record) => $record->libelleMois())
                            ->url(fn ($record) => route('documents.fiche-paie', $record), true),
                        TextEntry::make('jours_absence')->formatStateUsing(fn ($state) => (float) $state ? rtrim(rtrim(number_format((float) $state, 1, ',', ''), '0'), ',').' j' : '—'),
                        TextEntry::make('primes')->formatStateUsing($kmf),
                        TextEntry::make('avances')->formatStateUsing($kmf),
                        TextEntry::make('net')->formatStateUsing($kmf)->weight('bold'),
                        TextEntry::make('statut')->badge()->formatStateUsing(fn ($state) => $state === 'payee' ? 'Payé' : 'À payer')
                            ->color(fn ($state) => $state === 'payee' ? 'success' : 'warning'),
                    ])
                    ->placeholder('Aucun salaire préparé.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('nom')
            ->columns([
                TextColumn::make('nom')->label('Nom')->searchable()->weight('bold')->description(fn (Employe $record) => $record->poste),
                TextColumn::make('aujourdhui')->label('Aujourd\'hui')->badge()
                    ->state(fn (Employe $record) => Pointage::where('employe_id', $record->id)->whereDate('date', today())->first()?->statut)
                    ->placeholder('Non pointé'),
                TextColumn::make('telephone')->label('Téléphone')->toggleable(),
                TextColumn::make('salaire_base')->label('Salaire')->alignEnd()->formatStateUsing(fn ($state) => Operation::kmf($state)),
                TextColumn::make('avances')->label('Avances à retenir')->alignEnd()
                    ->state(fn (Employe $record) => $record->avancesEnCours())
                    ->formatStateUsing(fn ($state) => $state > 0 ? Operation::kmf($state) : '—')
                    ->color(fn ($state) => $state > 0 ? 'warning' : 'gray'),
                IconColumn::make('actif')->label('Actif')->boolean(),
            ])
            ->filters([TernaryFilter::make('actif')->label('Actif')->default(true)])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployes::route('/'),
            'view' => ViewEmploye::route('/{record}'),
        ];
    }
}
