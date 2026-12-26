<?php

namespace App\Filament\Resources\CommandeClients;

use App\Enums\StatutCommandeClient;
use App\Filament\Resources\CommandeClients\Pages\ListCommandeClients;
use App\Filament\Resources\CommandeClients\Pages\ViewCommandeClient;
use App\Models\CommandeClient;
use App\Models\ListeScolaire;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Commandes clients (réservations de manuels, colis de rentrée) : suivi au bureau. Création : caisse ou liste scolaire. */
class CommandeClientResource extends Resource
{
    protected static ?string $model = CommandeClient::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookmark;

    protected static string|UnitEnum|null $navigationGroup = 'Écoles et listes';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'commande client';

    protected static ?string $pluralModelLabel = 'commandes clients';

    protected static ?string $navigationLabel = 'Commandes et réservations';

    protected static ?string $slug = 'commandes-clients';

    protected static ?string $recordTitleAttribute = 'numero';

    public static function canAccess(): bool
    {
        return auth()->user()?->estAdmin() ?? false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = CommandeClient::where('statut', StatutCommandeClient::EnCours)->count();

        return $n ?: null;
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
                            TableColumn::make('Désignation'),
                            TableColumn::make('Qté')->alignment('end'),
                            TableColumn::make('Prix unit.')->alignment('end'),
                            TableColumn::make('Total')->alignment('end'),
                            TableColumn::make('En stock')->alignment('end'),
                        ])
                        ->schema([
                            TextEntry::make('designation'),
                            TextEntry::make('quantite')->numeric(maxDecimalPlaces: 3),
                            TextEntry::make('prix_unitaire')->formatStateUsing($kmf),
                            TextEntry::make('total')->formatStateUsing($kmf)->weight('bold'),
                            TextEntry::make('stock')
                                ->state(fn ($record) => rtrim(rtrim(number_format($record->produit?->stockTotal() ?? 0, 3, ',', ' '), '0'), ','))
                                ->badge()
                                ->color(fn ($record) => ($record->produit?->stockTotal() ?? 0) >= $record->unites() ? 'success' : 'danger'),
                        ]),
                    RepeatableEntry::make('acomptes')
                        ->label('Acomptes')
                        ->table([
                            TableColumn::make('N°'),
                            TableColumn::make('Date'),
                            TableColumn::make('Type'),
                            TableColumn::make('Mode'),
                            TableColumn::make('Montant')->alignment('end'),
                        ])
                        ->schema([
                            TextEntry::make('numero'),
                            TextEntry::make('created_at')->dateTime('d/m/Y H:i'),
                            TextEntry::make('type')->badge(),
                            TextEntry::make('mode')->placeholder('—'),
                            TextEntry::make('montant')->formatStateUsing($kmf)->weight('bold'),
                        ])
                        ->visible(fn (CommandeClient $c) => $c->acomptes()->exists()),
                ]),
            Section::make('Commande')
                ->columnSpan(1)
                ->schema([
                    TextEntry::make('statut')->badge(),
                    TextEntry::make('client.nom')->label('Client'),
                    TextEntry::make('client.telephone')->label('Téléphone')->placeholder('—'),
                    TextEntry::make('liste.titre')->label('Liste scolaire')->placeholder('—'),
                    TextEntry::make('date_prevue')->label('Prévue le')->date('d/m/Y')->placeholder('—'),
                    TextEntry::make('total')->formatStateUsing($kmf)->weight('bold')->size('lg'),
                    TextEntry::make('verse')->label('Acompte versé')->state(fn (CommandeClient $c) => $kmf($c->acompteVerse()))->color('success'),
                    TextEntry::make('reste')->label('Reste à payer')->state(fn (CommandeClient $c) => $kmf($c->resteAPayer()))->color('danger'),
                    TextEntry::make('vente.numero')->label('Vente / facture')->placeholder('—'),
                    TextEntry::make('notes')->placeholder('—'),
                    TextEntry::make('user.name')->label('Enregistrée par'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('numero')->label('N°')->searchable()->weight('bold'),
                TextColumn::make('created_at')->label('Date')->date('d/m/Y')->sortable(),
                TextColumn::make('client.nom')->label('Client')->searchable(),
                TextColumn::make('liste.niveau')->label('Liste')->placeholder('—')->toggleable(),
                TextColumn::make('total')->numeric(0)->suffix(' KMF')->alignEnd()->sortable(),
                TextColumn::make('verse')->label('Versé')->state(fn (CommandeClient $c) => number_format($c->acompteVerse(), 0, ',', ' ').' KMF')->alignEnd(),
                TextColumn::make('date_prevue')->label('Prévue')->date('d/m/Y')->placeholder('—')->sortable(),
                TextColumn::make('statut')->badge(),
            ])
            ->filters([
                SelectFilter::make('statut')->options(StatutCommandeClient::class)->multiple()
                    ->default([StatutCommandeClient::EnCours->value, StatutCommandeClient::Prete->value]),
                SelectFilter::make('liste_scolaire_id')->label('Liste scolaire')
                    ->options(fn () => ListeScolaire::orderByDesc('annee_scolaire')->orderBy('ecole')->get()->mapWithKeys(fn ($l) => [$l->id => $l->titre])->all())
                    ->searchable(),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['client', 'acomptes']))
            ->recordActions([ViewAction::make()->iconButton()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCommandeClients::route('/'),
            'view' => ViewCommandeClient::route('/{record}'),
        ];
    }
}
