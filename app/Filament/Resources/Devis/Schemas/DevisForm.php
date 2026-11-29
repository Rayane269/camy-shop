<?php

namespace App\Filament\Resources\Devis\Schemas;

use App\Enums\Ile;
use App\Enums\StatutDevis;
use App\Enums\TypeClient;
use App\Models\Client;
use App\Models\Produit;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class DevisForm
{
    /** Totaux calculés en direct à partir des lignes du formulaire. */
    public static function totaux(Get $get): array
    {
        $sousTotal = collect($get('lignes') ?? [])
            ->sum(fn ($l) => round((float) ($l['quantite'] ?? 0) * (float) ($l['prix_unitaire'] ?? 0)));
        $remise = min((float) ($get('remise') ?: 0), $sousTotal);

        return [$sousTotal, $remise, $sousTotal - $remise];
    }

    public static function kmf(float $v): string
    {
        return number_format($v, 0, ',', ' ').' KMF';
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Devis')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        Select::make('client_id')
                            ->label('Client')
                            ->relationship('client', 'nom', fn ($query) => $query->where('nom', '!=', Client::COMPTOIR))
                            ->getOptionLabelFromRecordUsing(fn (Client $c) => $c->nom.($c->telephone ? " · {$c->telephone}" : ''))
                            ->searchable(['nom', 'telephone'])
                            ->preload()
                            ->required()
                            ->live()
                            ->createOptionForm([
                                Select::make('type')->options(TypeClient::class)->default(TypeClient::Particulier)->required(),
                                TextInput::make('nom')->required(),
                                TextInput::make('telephone')->tel()->unique('clients', 'telephone'),
                                Select::make('ile')->label('Île')->options(Ile::class)->default(Ile::Ngazidja),
                                TextInput::make('localite')->label('Ville / village'),
                            ]),
                        TextInput::make('objet')
                            ->placeholder('Manuels CM2 — rentrée 2026, fournitures de bureau…')
                            ->maxLength(255),
                        TextInput::make('reference_client')
                            ->label('Réf. de la demande / du bon de commande')
                            ->placeholder('DA n° 2026/045, BC n° …')
                            ->helperText('Imprimée sur la proforma et reprise sur la facture')
                            ->maxLength(100),
                        DatePicker::make('date_devis')->label('Date')->default(today())->required(),
                        DatePicker::make('valable_jusqu_au')
                            ->label('Valable jusqu\'au')
                            ->default(fn () => today()->addDays((int) config('boutique.validite_devis', 30)))
                            ->required()
                            ->afterOrEqual('date_devis'),
                        Select::make('statut')
                            ->options(collect(StatutDevis::cases())->reject(fn ($s) => $s === StatutDevis::Facture)->mapWithKeys(fn ($s) => [$s->value => $s->label()]))
                            ->default(StatutDevis::Brouillon->value)
                            ->required()
                            ->visibleOn('edit'),
                    ]),

                Section::make('Total')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('apercu_sous_total')->label('Sous-total')
                            ->state(fn (Get $get) => static::kmf(static::totaux($get)[0])),
                        TextInput::make('remise')->label('Remise')->numeric()->minValue(0)->default(0)->suffix('KMF')->live(debounce: 500),
                        TextEntry::make('apercu_total')->label('Total de la proforma')
                            ->state(fn (Get $get) => static::kmf(static::totaux($get)[2]))
                            ->weight('bold')->size('lg')->color('primary'),
                    ]),

                Section::make('Lignes')
                    ->description('Choisissez un produit du catalogue, ou laissez vide pour une ligne libre (livraison, transport, installation…).')
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('lignes')
                            ->hiddenLabel()
                            ->relationship()
                            ->orderColumn('ordre')
                            ->defaultItems(1)
                            ->addActionLabel('Ajouter une ligne')
                            ->live(debounce: 500)
                            ->table([
                                TableColumn::make('Produit')->width('28%'),
                                TableColumn::make('Désignation')->width('34%'),
                                TableColumn::make('Qté')->width('10%'),
                                TableColumn::make('Prix unit. (KMF)')->width('14%'),
                                TableColumn::make('Total')->width('14%'),
                            ])
                            ->schema([
                                Select::make('produit_id')
                                    ->hiddenLabel()
                                    ->placeholder('Ligne libre')
                                    ->searchable()
                                    ->getSearchResultsUsing(fn (string $search) => Produit::where('actif', true)
                                        ->where(fn ($q) => $q->whereLike('nom', "%{$search}%")->orWhereLike('reference', "%{$search}%"))
                                        ->limit(30)->get()
                                        ->mapWithKeys(fn (Produit $p) => [$p->id => "{$p->reference} — {$p->nom}"]))
                                    ->getOptionLabelUsing(fn ($value) => ($p = Produit::withTrashed()->find($value)) ? "{$p->reference} — {$p->nom}" : null)
                                    ->live()
                                    ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                        if (! $state || ! ($p = Produit::find($state))) {
                                            return;
                                        }
                                        $client = Client::find($get('../../client_id')) ?? new Client(['type' => TypeClient::Particulier]);
                                        $set('designation', $p->nom);
                                        $set('prix_unitaire', $client->prixPour($p));
                                    }),
                                TextInput::make('designation')->hiddenLabel()->required()->maxLength(255),
                                TextInput::make('quantite')->hiddenLabel()->numeric()->minValue(0.001)->default(1)->required(),
                                TextInput::make('prix_unitaire')->hiddenLabel()->numeric()->minValue(0)->required(),
                                TextEntry::make('total_ligne')->hiddenLabel()
                                    ->state(fn (Get $get) => static::kmf(round((float) $get('quantite') * (float) $get('prix_unitaire')))),
                            ]),
                    ]),

                Section::make('Conditions')
                    ->columnSpanFull()
                    ->collapsible()
                    ->schema([
                        Textarea::make('conditions')
                            ->hiddenLabel()
                            ->rows(3)
                            ->default(fn () => config('boutique.conditions_devis')),
                    ]),
            ]);
    }
}
