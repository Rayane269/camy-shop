<?php

namespace App\Filament\Resources\CommandeAchats\Schemas;

use App\Enums\StatutCommandeAchat;
use App\Models\CommandeAchat;
use App\Models\Fournisseur;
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

class CommandeAchatForm
{
    public const DEVISES = ['KMF' => 'KMF — Franc comorien', 'EUR' => 'EUR — Euro', 'USD' => 'USD — Dollar', 'MGA' => 'MGA — Ariary', 'TZS' => 'TZS — Shilling tanzanien', 'AED' => 'AED — Dirham', 'CNY' => 'CNY — Yuan'];

    /** [valeur marchandises en devise, en KMF, frais, coefficient] calculés depuis le formulaire. */
    public static function calcul(Get $get, string $prefixe = ''): array
    {
        $v = fn (string $champ) => $get($prefixe.$champ);
        $devise = collect($v('lignes') ?? [])->sum(fn ($l) => (float) ($l['quantite'] ?? 0) * (float) ($l['prix_unitaire'] ?? 0));
        $kmf = $devise * (float) ($v('taux_change') ?: 0);
        $frais = (float) $v('frais_transport') + (float) $v('frais_douane') + (float) $v('frais_transit') + (float) $v('frais_autres');
        $coef = $kmf > 0 ? ($kmf + $frais) / $kmf : 1;

        return [$devise, $kmf, $frais, $coef];
    }

    private static function nombre(float $v, int $dec = 0): string
    {
        return number_format($v, $dec, ',', ' ');
    }

    public static function configure(Schema $schema): Schema
    {
        // Lignes verrouillées dès qu'une réception a eu lieu
        $lignesVerrouillees = fn (?CommandeAchat $record) => $record && ! in_array($record->statut, [StatutCommandeAchat::Brouillon, StatutCommandeAchat::Commandee]);

        return $schema
            ->columns(3)
            ->components([
                Section::make('Commande')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        Select::make('fournisseur_id')
                            ->label('Fournisseur')
                            ->relationship('fournisseur', 'nom')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set) {
                                $devise = Fournisseur::find($state)?->devise ?? 'KMF';
                                $set('devise', $devise);
                                $set('taux_change', config("boutique.taux_change.{$devise}", 1));
                            })
                            ->createOptionForm([
                                TextInput::make('nom')->required(),
                                TextInput::make('pays'),
                                TextInput::make('telephone')->label('Téléphone / WhatsApp'),
                                Select::make('devise')->options(self::DEVISES)->default('USD')->required(),
                            ])
                            ->disabled($lignesVerrouillees),
                        TextInput::make('reference_fournisseur')->label('Réf. fournisseur (proforma)'),
                        DatePicker::make('date_commande')->label('Date de commande')->default(today())->required(),
                        DatePicker::make('date_livraison_prevue')->label('Arrivée prévue'),
                        Select::make('devise')
                            ->options(self::DEVISES)
                            ->default('USD')
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn ($state, Set $set) => $set('taux_change', config("boutique.taux_change.{$state}", 1)))
                            ->disabled($lignesVerrouillees)
                            ->dehydrated(),
                        TextInput::make('taux_change')
                            ->label('Taux de change')
                            ->helperText(fn (Get $get) => '1 '.($get('devise') ?: 'USD').' = ? KMF (taux réellement payé)')
                            ->numeric()
                            ->minValue(0.0001)
                            ->default(fn () => config('boutique.taux_change.USD'))
                            ->required()
                            ->live(debounce: 500)
                            ->disabled($lignesVerrouillees)
                            ->dehydrated(),
                    ]),

                Section::make('Coût de revient')
                    ->columnSpan(1)
                    ->description('Calculé en direct')
                    ->schema([
                        TextEntry::make('apercu_devise')->label('Marchandises')
                            ->state(fn (Get $get) => static::nombre(static::calcul($get)[0], 2).' '.($get('devise') ?: '')),
                        TextEntry::make('apercu_kmf')->label('Marchandises en KMF')
                            ->state(fn (Get $get) => static::nombre(static::calcul($get)[1]).' KMF'),
                        TextEntry::make('apercu_frais')->label('Frais d\'approche')
                            ->state(fn (Get $get) => static::nombre(static::calcul($get)[2]).' KMF'),
                        TextEntry::make('apercu_coef')->label('Coefficient d\'approche')
                            ->state(fn (Get $get) => '× '.static::nombre(static::calcul($get)[3], 3))
                            ->helperText('Chaque article coûtera son prix fournisseur converti × ce coefficient.')
                            ->weight('bold')->color('primary'),
                    ]),

                Section::make('Articles commandés')
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('lignes')
                            ->hiddenLabel()
                            ->relationship()
                            ->defaultItems(1)
                            ->addActionLabel('Ajouter un article')
                            ->live(debounce: 500)
                            ->disabled($lignesVerrouillees)
                            ->table([
                                TableColumn::make('Produit')->width('40%'),
                                TableColumn::make('Quantité')->width('14%'),
                                TableColumn::make('Prix unit. (devise)')->width('16%'),
                                TableColumn::make('Total (devise)')->width('15%'),
                                TableColumn::make('Revient unit. (KMF)')->width('15%'),
                            ])
                            ->schema([
                                Select::make('produit_id')
                                    ->hiddenLabel()
                                    ->required()
                                    ->searchable()
                                    ->getSearchResultsUsing(fn (string $search) => Produit::where('actif', true)
                                        ->where(fn ($q) => $q->whereLike('nom', "%{$search}%")->orWhereLike('reference', "%{$search}%"))
                                        ->limit(30)->get()
                                        ->mapWithKeys(fn (Produit $p) => [$p->id => "{$p->reference} — {$p->nom}"]))
                                    ->getOptionLabelUsing(fn ($value) => ($p = Produit::withTrashed()->find($value)) ? "{$p->reference} — {$p->nom}" : null)
                                    ->distinct(),
                                TextInput::make('quantite')->hiddenLabel()->numeric()->minValue(0.001)->default(1)->required(),
                                TextInput::make('prix_unitaire')->hiddenLabel()->numeric()->minValue(0)->required(),
                                TextEntry::make('total_devise')->hiddenLabel()
                                    ->state(fn (Get $get) => static::nombre((float) $get('quantite') * (float) $get('prix_unitaire'), 2)),
                                TextEntry::make('revient')->hiddenLabel()
                                    ->state(function (Get $get) {
                                        [, , , $coef] = static::calcul($get, '../../');

                                        return static::nombre((float) $get('prix_unitaire') * (float) $get('../../taux_change') * $coef);
                                    })
                                    ->weight('bold'),
                            ]),
                    ]),

                Section::make('Frais d\'approche (en KMF)')
                    ->description('Tout ce qu\'il faut payer pour amener la marchandise jusqu\'au magasin. Répartis sur les articles au prorata de leur valeur.')
                    ->columnSpanFull()
                    ->columns(4)
                    ->schema([
                        TextInput::make('frais_transport')->label('Fret / transport')->numeric()->minValue(0)->default(0)->suffix('KMF')->live(debounce: 500),
                        TextInput::make('frais_douane')->label('Douane / taxes')->numeric()->minValue(0)->default(0)->suffix('KMF')->live(debounce: 500),
                        TextInput::make('frais_transit')->label('Transitaire / port')->numeric()->minValue(0)->default(0)->suffix('KMF')->live(debounce: 500),
                        TextInput::make('frais_autres')->label('Autres (bateau inter-îles…)')->numeric()->minValue(0)->default(0)->suffix('KMF')->live(debounce: 500),
                    ]),

                Textarea::make('notes')->label('Remarques')->rows(2)->columnSpanFull(),
            ]);
    }
}
