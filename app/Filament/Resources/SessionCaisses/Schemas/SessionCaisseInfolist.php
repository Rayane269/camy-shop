<?php

namespace App\Filament\Resources\SessionCaisses\Schemas;

use App\Enums\ModePaiement;
use App\Models\SessionCaisse;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SessionCaisseInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $kmf = fn ($state) => number_format((float) $state, 0, ',', ' ').' KMF';

        // Une ligne par moyen de paiement utilisé
        $parMode = collect(ModePaiement::cases())->map(fn (ModePaiement $m) => TextEntry::make("mode_{$m->value}")
            ->label($m->label())
            ->state(fn (SessionCaisse $s) => ($s->totauxParMode()[$m->value] ?? 0) - ($s->remboursementsParMode()[$m->value] ?? 0))
            ->formatStateUsing($kmf)
            ->visible(fn (SessionCaisse $s) => isset($s->totauxParMode()[$m->value]) || isset($s->remboursementsParMode()[$m->value])))
            ->all();

        return $schema
            ->columns(3)
            ->components([
                Section::make('Session')
                    ->schema([
                        TextEntry::make('statut')
                            ->state(fn (SessionCaisse $s) => $s->estOuverte() ? 'Ouverte' : 'Clôturée')
                            ->badge()
                            ->color(fn (string $state) => $state === 'Ouverte' ? 'success' : 'gray'),
                        TextEntry::make('user.name')->label('Caissier'),
                        TextEntry::make('depot.nom')->label('Dépôt'),
                        TextEntry::make('ouverte_le')->label('Ouverture')->dateTime('d/m/Y H:i'),
                        TextEntry::make('fermee_le')->label('Clôture')->dateTime('d/m/Y H:i')->placeholder('En cours'),
                    ]),
                Section::make('Encaissements nets par moyen')
                    ->schema([
                        TextEntry::make('ventes_count')->label('Nombre de ventes')
                            ->state(fn (SessionCaisse $s) => $s->ventes()->count()),
                        ...$parMode,
                    ]),
                Section::make('Contrôle des espèces')
                    ->schema([
                        TextEntry::make('fond_initial')->label('Fond de caisse')->formatStateUsing($kmf),
                        TextEntry::make('especes_attendues')->label('Espèces attendues')
                            ->state(fn (SessionCaisse $s) => $s->estOuverte() ? $s->especesAttendues() : $s->especes_attendues)
                            ->formatStateUsing($kmf)->weight('bold'),
                        TextEntry::make('especes_comptees')->label('Espèces comptées')->formatStateUsing($kmf)->placeholder('—'),
                        TextEntry::make('ecart')
                            ->label('Écart')
                            ->placeholder('—')
                            ->formatStateUsing(fn ($state) => ((float) $state > 0 ? '+' : '').number_format((float) $state, 0, ',', ' ').' KMF')
                            ->color(fn ($state) => (float) $state < 0 ? 'danger' : ((float) $state > 0 ? 'success' : 'gray'))
                            ->weight('bold'),
                        TextEntry::make('notes')->label('Remarques')->placeholder('—'),
                    ]),
            ]);
    }
}
