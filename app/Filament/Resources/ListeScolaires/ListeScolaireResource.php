<?php

namespace App\Filament\Resources\ListeScolaires;

use App\Enums\TypeClient;
use App\Filament\Resources\ListeScolaires\Pages\CreateListeScolaire;
use App\Filament\Resources\ListeScolaires\Pages\EditListeScolaire;
use App\Filament\Resources\ListeScolaires\Pages\ListListeScolaires;
use App\Filament\Resources\ListeScolaires\Pages\ViewListeScolaire;
use App\Models\Client;
use App\Models\ListeScolaire;
use App\Models\Produit;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn as InfoColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Listes de fournitures et de manuels par école, classe et année scolaire.
 * Elles servent à la caisse (un clic charge la liste), aux commandes de colis de rentrée,
 * aux proformas pour les écoles et à prévoir les achats avant la rentrée.
 */
class ListeScolaireResource extends Resource
{
    protected static ?string $model = ListeScolaire::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|UnitEnum|null $navigationGroup = 'Écoles et listes';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'liste scolaire';

    protected static ?string $pluralModelLabel = 'listes scolaires';

    protected static ?string $navigationLabel = 'Listes scolaires';

    protected static ?string $slug = 'listes-scolaires';

    protected static ?string $recordTitleAttribute = 'titre';

    public static function canAccess(): bool
    {
        return auth()->user()?->estAdmin() || auth()->user()?->peutGererStock();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Classe')
                ->columnSpan(2)
                ->columns(3)
                ->schema([
                    TextInput::make('ecole')
                        ->label('École')
                        ->required()
                        ->maxLength(255)
                        ->datalist(fn () => ListeScolaire::distinct()->orderBy('ecole')->pluck('ecole')->all())
                        ->columnSpan(2),
                    TextInput::make('niveau')
                        ->label('Classe')
                        ->required()
                        ->datalist(ListeScolaire::NIVEAUX),
                    TextInput::make('annee_scolaire')
                        ->label('Année scolaire')
                        ->required()
                        ->regex('/^\d{4}-\d{4}$/')
                        ->default(fn () => ListeScolaire::anneeEnCours())
                        ->placeholder('2026-2027'),
                    Select::make('client_id')
                        ->label('L\'école est cliente (facultatif)')
                        ->helperText('Pour lui faire une proforma ou une facture du colis complet')
                        ->options(fn () => Client::where('type', TypeClient::Ecole)->orderBy('nom')->pluck('nom', 'id'))
                        ->searchable()
                        ->columnSpan(2),
                    Toggle::make('actif')->label('Proposée à la caisse')->default(true)->inline(false),
                    Textarea::make('notes')->rows(2)->columnSpanFull()->placeholder('Ex. couvrir tous les livres en plastique transparent'),
                ]),
            Section::make('Aide')
                ->columnSpan(1)
                ->schema([
                    TextEntry::make('aide')->hiddenLabel()->state('Recopiez la liste telle que l\'école la donne aux parents. Choisissez l\'article du catalogue correspondant à chaque ligne : la désignation reste celle de l\'école. Une ligne sans article (blouse, uniforme…) apparaît sur la liste mais n\'est pas vendue.'),
                ]),
            Section::make('Articles de la liste')
                ->columnSpanFull()
                ->schema([
                    Repeater::make('lignes')
                        ->hiddenLabel()
                        ->relationship()
                        ->orderColumn('ordre')
                        ->defaultItems(1)
                        ->addActionLabel('Ajouter un article')
                        ->table([
                            TableColumn::make('Article du catalogue')->width('34%'),
                            TableColumn::make('Désignation (comme sur la liste)')->width('40%'),
                            TableColumn::make('Qté')->width('12%'),
                            TableColumn::make('Facultatif')->width('14%'),
                        ])
                        ->schema([
                            Select::make('produit_id')
                                ->hiddenLabel()
                                ->placeholder('Pas au catalogue')
                                ->searchable()
                                ->getSearchResultsUsing(fn (string $search) => Produit::where('actif', true)->recherche($search)
                                    ->limit(30)->get()
                                    ->mapWithKeys(fn (Produit $p) => [$p->id => "{$p->nom} — ".number_format((float) $p->prix_vente, 0, ',', ' ').' KMF']))
                                ->getOptionLabelUsing(fn ($value) => Produit::withTrashed()->find($value)?->nom)
                                ->live()
                                ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                    if ($state && blank($get('designation')) && ($p = Produit::find($state))) {
                                        $set('designation', $p->nom);
                                    }
                                }),
                            TextInput::make('designation')->hiddenLabel()->required()->maxLength(255),
                            TextInput::make('quantite')->hiddenLabel()->numeric()->minValue(0.001)->default(1)->required(),
                            Toggle::make('facultatif')->hiddenLabel(),
                        ]),
                ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $kmf = fn ($state) => number_format((float) $state, 0, ',', ' ').' KMF';

        return $schema->columns(3)->components([
            Section::make('Articles')
                ->columnSpan(2)
                ->schema([
                    RepeatableEntry::make('lignes')
                        ->hiddenLabel()
                        ->table([
                            InfoColumn::make('Désignation'),
                            InfoColumn::make('Article'),
                            InfoColumn::make('Qté')->alignment('end'),
                            InfoColumn::make('Prix détail')->alignment('end'),
                            InfoColumn::make('Stock')->alignment('end'),
                        ])
                        ->schema([
                            TextEntry::make('designation')->suffix(fn ($record) => $record->facultatif ? ' (facultatif)' : ''),
                            TextEntry::make('produit.nom')->placeholder('Pas au catalogue')->color(fn ($record) => $record->produit ? null : 'danger'),
                            TextEntry::make('quantite')->numeric(maxDecimalPlaces: 3),
                            TextEntry::make('prix')->state(fn ($record) => $record->produit ? $kmf((float) $record->quantite * (float) $record->produit->prix_vente) : '—'),
                            TextEntry::make('stock')->state(fn ($record) => $record->produit ? rtrim(rtrim(number_format($record->produit->stockTotal(), 3, ',', ' '), '0'), ',') : '—')
                                ->badge()
                                ->color(fn ($record) => ! $record->produit ? 'gray' : ($record->produit->stockTotal() >= (float) $record->quantite ? 'success' : 'danger')),
                        ]),
                    TextEntry::make('notes')->placeholder('—'),
                ]),
            Section::make('Liste')
                ->columnSpan(1)
                ->schema([
                    TextEntry::make('ecole')->label('École')->weight('bold'),
                    TextEntry::make('niveau')->label('Classe')->badge(),
                    TextEntry::make('annee_scolaire')->label('Année'),
                    TextEntry::make('client.nom')->label('École cliente')->placeholder('—'),
                    TextEntry::make('prix_detail')->label('Prix de la liste (parent)')
                        ->state(fn (ListeScolaire $l) => $kmf($l->prixPour()))->weight('bold')->size('lg')->color('primary'),
                    TextEntry::make('prix_gros')->label('Prix école / revendeur')
                        ->state(fn (ListeScolaire $l) => $kmf($l->prixPour(new Client(['type' => TypeClient::Ecole])))),
                    IconEntry::make('actif')->label('Proposée à la caisse')->boolean(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('ecole')
            ->columns([
                TextColumn::make('ecole')->label('École')->searchable()->sortable()->weight('bold'),
                TextColumn::make('niveau')->label('Classe')->badge()->searchable()->sortable(),
                TextColumn::make('annee_scolaire')->label('Année')->sortable(),
                TextColumn::make('lignes_count')->label('Articles')->counts('lignes')->alignEnd(),
                TextColumn::make('prix')->label('Prix parent')->state(fn (ListeScolaire $l) => number_format($l->prixPour(), 0, ',', ' ').' KMF')->alignEnd(),
                TextColumn::make('commandes_count')->label('Colis commandés')->counts('commandes')->alignEnd()->toggleable(),
                IconColumn::make('actif')->boolean()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('annee_scolaire')->label('Année')
                    ->options(fn () => ListeScolaire::distinct()->orderByDesc('annee_scolaire')->pluck('annee_scolaire', 'annee_scolaire')->all())
                    ->default(fn () => ListeScolaire::anneeEnCours()),
                SelectFilter::make('ecole')->label('École')
                    ->options(fn () => ListeScolaire::distinct()->orderBy('ecole')->pluck('ecole', 'ecole')->all()),
                TernaryFilter::make('actif'),
            ])
            ->recordActions([
                Action::make('imprimer')
                    ->label('Imprimer')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->iconButton()
                    ->url(fn (ListeScolaire $l) => route('documents.liste', $l))
                    ->openUrlInNewTab(),
                ViewAction::make()->iconButton(),
                EditAction::make()->iconButton(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListListeScolaires::route('/'),
            'create' => CreateListeScolaire::route('/create'),
            'view' => ViewListeScolaire::route('/{record}'),
            'edit' => EditListeScolaire::route('/{record}/edit'),
        ];
    }
}
