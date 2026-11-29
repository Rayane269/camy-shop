<?php

namespace App\Filament\Resources\Ventes\Schemas;

use App\Filament\Resources\Ventes\Tables\VentesTable;
use App\Models\Vente;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class VenteInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $kmf = fn ($state) => number_format((float) $state, 0, ',', ' ').' KMF';

        return $schema
            ->columns(3)
            ->components([
                Section::make('Articles')
                    ->columnSpan(2)
                    ->schema([
                        RepeatableEntry::make('lignes')
                            ->hiddenLabel()
                            ->table([
                                RepeatableEntry\TableColumn::make('Article'),
                                RepeatableEntry\TableColumn::make('Qté')->alignment('end'),
                                RepeatableEntry\TableColumn::make('Retourné')->alignment('end'),
                                RepeatableEntry\TableColumn::make('Prix unit.')->alignment('end'),
                                RepeatableEntry\TableColumn::make('Total')->alignment('end'),
                            ])
                            ->schema([
                                TextEntry::make('designation'),
                                TextEntry::make('quantite')->numeric(maxDecimalPlaces: 3),
                                TextEntry::make('quantite_retournee')->numeric(maxDecimalPlaces: 3)
                                    ->formatStateUsing(fn ($state) => (float) $state > 0 ? rtrim(rtrim(number_format((float) $state, 3, ',', ' '), '0'), ',') : '—'),
                                TextEntry::make('prix_unitaire')->formatStateUsing($kmf),
                                TextEntry::make('total')->formatStateUsing($kmf)->weight('bold'),
                            ]),
                    ]),

                Section::make('Vente')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('statut')->badge()->color(fn (string $state) => VentesTable::statutCouleur($state)),
                        TextEntry::make('created_at')->label('Date')->dateTime('d/m/Y H:i'),
                        TextEntry::make('client.nom')->label('Client'),
                        TextEntry::make('user.name')->label('Établie par'),
                        TextEntry::make('origine')->state(fn (Vente $v) => $v->estFactureBureau() ? 'Facture du bureau' : 'Vente en caisse')->badge(),
                        TextEntry::make('date_echeance')->label('Échéance')->date('d/m/Y')
                            ->visible(fn (Vente $v) => $v->resteDu() > 0 && $v->date_echeance)
                            ->color(fn (Vente $v) => $v->enRetard() ? 'danger' : null),
                        TextEntry::make('sous_total')->label('Sous-total')->formatStateUsing($kmf)
                            ->visible(fn (Vente $v) => (float) $v->remise > 0),
                        TextEntry::make('remise')->formatStateUsing(fn ($state) => '− '.$kmf($state))
                            ->visible(fn (Vente $v) => (float) $v->remise > 0),
                        TextEntry::make('total')->formatStateUsing($kmf)->weight('bold')->size('lg'),
                        TextEntry::make('total_retourne')->label('Retours')->formatStateUsing(fn ($state) => '− '.$kmf($state))
                            ->visible(fn (Vente $v) => (float) $v->total_retourne > 0),
                        TextEntry::make('montant_paye')->label('Payé')->formatStateUsing($kmf),
                        TextEntry::make('montant_rembourse')->label('Remboursé')->formatStateUsing($kmf)
                            ->visible(fn (Vente $v) => (float) $v->montant_rembourse > 0),
                        TextEntry::make('reste_du')->label('Reste dû')
                            ->state(fn (Vente $v) => $v->resteDu())
                            ->formatStateUsing($kmf)
                            ->color('danger')->weight('bold')
                            ->visible(fn (Vente $v) => $v->resteDu() > 0),
                        TextEntry::make('marge')
                            ->label('Marge brute')
                            ->state(fn (Vente $v) => $v->netAPayer() - $v->coutTotal())
                            ->formatStateUsing($kmf)
                            ->visible(fn () => auth()->user()?->estAdmin()),
                        TextEntry::make('reference_client')->label('Bon de commande du client')->placeholder('—')
                            ->visible(fn (Vente $v) => filled($v->reference_client)),
                        TextEntry::make('notes')->placeholder('—'),
                    ]),

                Section::make('Paiements')
                    ->columnSpan(2)
                    ->schema([
                        RepeatableEntry::make('paiements')
                            ->hiddenLabel()
                            ->placeholder('Aucun paiement')
                            ->table([
                                RepeatableEntry\TableColumn::make('Date'),
                                RepeatableEntry\TableColumn::make('Moyen'),
                                RepeatableEntry\TableColumn::make('Référence'),
                                RepeatableEntry\TableColumn::make('Montant')->alignment('end'),
                            ])
                            ->schema([
                                TextEntry::make('created_at')->dateTime('d/m/Y H:i'),
                                TextEntry::make('mode')->badge(),
                                TextEntry::make('reference')->placeholder('—'),
                                TextEntry::make('montant')->formatStateUsing($kmf),
                            ]),
                    ]),

                Section::make('Retours')
                    ->columnSpan(2)
                    ->visible(fn (Vente $v) => $v->retours()->exists())
                    ->schema([
                        RepeatableEntry::make('retours')
                            ->hiddenLabel()
                            ->table([
                                RepeatableEntry\TableColumn::make('N°'),
                                RepeatableEntry\TableColumn::make('Date'),
                                RepeatableEntry\TableColumn::make('Motif'),
                                RepeatableEntry\TableColumn::make('Valeur')->alignment('end'),
                                RepeatableEntry\TableColumn::make('Remboursé')->alignment('end'),
                            ])
                            ->schema([
                                TextEntry::make('numero'),
                                TextEntry::make('created_at')->dateTime('d/m/Y H:i'),
                                TextEntry::make('motif'),
                                TextEntry::make('total')->formatStateUsing($kmf),
                                TextEntry::make('montant_rembourse')->formatStateUsing($kmf),
                            ]),
                    ]),
            ]);
    }
}
