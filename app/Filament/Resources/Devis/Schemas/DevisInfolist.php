<?php

namespace App\Filament\Resources\Devis\Schemas;

use App\Filament\Resources\Ventes\VenteResource;
use App\Models\Devis;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DevisInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $kmf = fn ($state) => number_format((float) $state, 0, ',', ' ').' KMF';

        return $schema
            ->columns(3)
            ->components([
                Section::make('Lignes')
                    ->columnSpan(2)
                    ->schema([
                        RepeatableEntry::make('lignes')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make('Désignation'),
                                TableColumn::make('Qté')->alignment('end'),
                                TableColumn::make('Prix unit.')->alignment('end'),
                                TableColumn::make('Total')->alignment('end'),
                            ])
                            ->schema([
                                TextEntry::make('designation'),
                                TextEntry::make('quantite')->numeric(maxDecimalPlaces: 3),
                                TextEntry::make('prix_unitaire')->formatStateUsing($kmf),
                                TextEntry::make('total')->formatStateUsing($kmf)->weight('bold'),
                            ]),
                        TextEntry::make('conditions')->placeholder('—'),
                    ]),
                Section::make('Devis')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('statut')->badge(),
                        TextEntry::make('client.nom')->label('Client'),
                        TextEntry::make('client.telephone')->label('Téléphone')->placeholder('—'),
                        TextEntry::make('objet')->placeholder('—'),
                        TextEntry::make('reference_client')->label('Réf. client (DA / BC)')->placeholder('—'),
                        TextEntry::make('date_devis')->label('Date')->date('d/m/Y'),
                        TextEntry::make('valable_jusqu_au')->label('Valable jusqu\'au')->date('d/m/Y')
                            ->color(fn (Devis $d) => $d->estExpire() ? 'danger' : null)
                            ->helperText(fn (Devis $d) => $d->estExpire() ? 'Proforma expirée' : null),
                        TextEntry::make('sous_total')->label('Sous-total')->formatStateUsing($kmf)->visible(fn (Devis $d) => (float) $d->remise > 0),
                        TextEntry::make('remise')->formatStateUsing(fn ($state) => '− '.$kmf($state))->visible(fn (Devis $d) => (float) $d->remise > 0),
                        TextEntry::make('total')->formatStateUsing($kmf)->weight('bold')->size('lg'),
                        TextEntry::make('vente.numero')
                            ->label('Facture')
                            ->url(fn (Devis $d) => $d->vente ? VenteResource::getUrl('view', ['record' => $d->vente]) : null)
                            ->color('primary')
                            ->visible(fn (Devis $d) => $d->vente_id !== null),
                        TextEntry::make('user.name')->label('Établi par'),
                    ]),
            ]);
    }
}
