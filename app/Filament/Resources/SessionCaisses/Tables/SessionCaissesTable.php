<?php

namespace App\Filament\Resources\SessionCaisses\Tables;

use App\Models\SessionCaisse;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SessionCaissesTable
{
    public static function configure(Table $table): Table
    {
        $kmf = fn ($state) => $state === null ? '—' : number_format((float) $state, 0, ',', ' ').' KMF';

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label('N°'),
                TextColumn::make('user.name')->label('Caissier'),
                TextColumn::make('ouverte_le')->label('Ouverture')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('fermee_le')->label('Clôture')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextColumn::make('statut')
                    ->state(fn (SessionCaisse $s) => $s->estOuverte() ? 'Ouverte' : 'Clôturée')
                    ->badge()
                    ->color(fn (string $state) => $state === 'Ouverte' ? 'success' : 'gray'),
                TextColumn::make('ventes_count')->label('Ventes')->alignEnd(),
                TextColumn::make('ventes_sum_total')->label('Chiffre d\'affaires')->formatStateUsing($kmf)->alignEnd(),
                TextColumn::make('ecart')
                    ->label('Écart espèces')
                    ->formatStateUsing(fn ($state) => $state === null ? '—' : ((float) $state > 0 ? '+' : '').number_format((float) $state, 0, ',', ' ').' KMF')
                    ->color(fn ($state) => $state === null || (float) $state == 0 ? 'gray' : ((float) $state < 0 ? 'danger' : 'success'))
                    ->weight('bold')
                    ->alignEnd(),
            ])
            ->filters([
                SelectFilter::make('user_id')->label('Caissier')->relationship('user', 'name'),
            ])
            ->recordActions([
                Action::make('rapport')
                    ->label('Rapport')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->color('gray')
                    ->iconButton()
                    ->url(fn (SessionCaisse $s) => route('caisse.rapport', $s))
                    ->openUrlInNewTab(),
                ViewAction::make()->iconButton(),
            ]);
    }
}
