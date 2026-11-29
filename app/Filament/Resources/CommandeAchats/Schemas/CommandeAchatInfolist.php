<?php

namespace App\Filament\Resources\CommandeAchats\Schemas;

use App\Models\CommandeAchat;
use App\Models\CommandeAchatLigne;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CommandeAchatInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $kmf = fn ($state) => number_format((float) $state, 0, ',', ' ').' KMF';
        $q = fn ($state) => rtrim(rtrim(number_format((float) $state, 3, ',', ' '), '0'), ',');

        return $schema
            ->columns(3)
            ->components([
                Section::make('Articles')
                    ->columnSpan(2)
                    ->schema([
                        RepeatableEntry::make('lignes')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make('Produit'),
                                TableColumn::make('Commandé')->alignment('end'),
                                TableColumn::make('Reçu')->alignment('end'),
                                TableColumn::make('Prix (devise)')->alignment('end'),
                                TableColumn::make('Revient unit.')->alignment('end'),
                            ])
                            ->schema([
                                TextEntry::make('produit.nom'),
                                TextEntry::make('quantite')->formatStateUsing($q),
                                TextEntry::make('quantite_recue')
                                    ->formatStateUsing($q)
                                    ->color(fn (CommandeAchatLigne $record) => $record->resteARecevoir() > 0 ? ((float) $record->quantite_recue > 0 ? 'warning' : 'gray') : 'success'),
                                TextEntry::make('prix_unitaire')->formatStateUsing(fn ($state, CommandeAchatLigne $record) => number_format((float) $state, 2, ',', ' ').' '.$record->commande->devise),
                                TextEntry::make('revient')
                                    ->state(fn (CommandeAchatLigne $record) => (float) $record->prix_unitaire * (float) $record->commande->taux_change * $record->commande->coefficientApproche())
                                    ->formatStateUsing($kmf)
                                    ->weight('bold'),
                            ]),
                    ]),

                Section::make('Commande')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('statut')->badge(),
                        TextEntry::make('fournisseur.nom')->label('Fournisseur'),
                        TextEntry::make('reference_fournisseur')->label('Réf. fournisseur')->placeholder('—'),
                        TextEntry::make('date_commande')->label('Date')->date('d/m/Y'),
                        TextEntry::make('date_livraison_prevue')->label('Arrivée prévue')->date('d/m/Y')->placeholder('—'),
                        TextEntry::make('total_devise')->label('Marchandises')
                            ->state(fn (CommandeAchat $c) => number_format($c->totalDevise(), 2, ',', ' ').' '.$c->devise),
                        TextEntry::make('taux_change')->label('Taux')
                            ->formatStateUsing(fn ($state, CommandeAchat $c) => "1 {$c->devise} = ".rtrim(rtrim(number_format((float) $state, 4, ',', ' '), '0'), ',').' KMF'),
                    ]),

                Section::make('Coût de revient')
                    ->columnSpan(1)
                    ->columnStart(3)
                    ->schema([
                        TextEntry::make('marchandises_kmf')->label('Marchandises (KMF)')->state(fn (CommandeAchat $c) => $c->totalMarchandisesKmf())->formatStateUsing($kmf),
                        TextEntry::make('frais_transport')->label('Fret / transport')->formatStateUsing($kmf),
                        TextEntry::make('frais_douane')->label('Douane / taxes')->formatStateUsing($kmf),
                        TextEntry::make('frais_transit')->label('Transitaire / port')->formatStateUsing($kmf),
                        TextEntry::make('frais_autres')->label('Autres')->formatStateUsing($kmf)->visible(fn (CommandeAchat $c) => (float) $c->frais_autres > 0),
                        TextEntry::make('total_revient')->label('Coût total au magasin')->state(fn (CommandeAchat $c) => $c->coutDeRevientTotal())->formatStateUsing($kmf)->weight('bold')->size('lg'),
                        TextEntry::make('coef')->label('Coefficient d\'approche')
                            ->state(fn (CommandeAchat $c) => '× '.number_format($c->coefficientApproche(), 3, ',', ' '))
                            ->color('primary')->weight('bold'),
                        TextEntry::make('paye')->label('Réglé au fournisseur')
                            ->visible(fn () => auth()->user()->estAdmin())
                            ->state(fn (CommandeAchat $c) => $c->montantPaye())->formatStateUsing($kmf)
                            ->helperText(fn (CommandeAchat $c) => $c->resteAPayer() > 0 ? 'Reste '.number_format($c->resteAPayer(), 0, ',', ' ').' KMF' : 'Soldé')
                            ->color(fn (CommandeAchat $c) => $c->resteAPayer() > 0 ? 'warning' : 'success'),
                    ]),

                Section::make('Réceptions')
                    ->columnSpan(2)
                    ->visible(fn (CommandeAchat $c) => $c->receptions()->exists())
                    ->schema([
                        RepeatableEntry::make('receptions')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make('N°'),
                                TableColumn::make('Date'),
                                TableColumn::make('Dépôt'),
                                TableColumn::make('BL'),
                                TableColumn::make('Articles'),
                            ])
                            ->schema([
                                TextEntry::make('numero'),
                                TextEntry::make('date_reception')->date('d/m/Y'),
                                TextEntry::make('depot.nom'),
                                TextEntry::make('reference_bl')->placeholder('—'),
                                TextEntry::make('resume')->state(fn ($record) => $record->lignes->map(fn ($l) => rtrim(rtrim(number_format((float) $l->quantite, 3, ',', ''), '0'), ',').' × '.$l->produit->nom)->join(', ')),
                            ]),
                    ]),

                TextEntry::make('notes')->label('Remarques')->placeholder('—')->columnSpanFull(),
            ]);
    }
}
