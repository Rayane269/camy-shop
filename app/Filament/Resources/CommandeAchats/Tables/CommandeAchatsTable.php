<?php

namespace App\Filament\Resources\CommandeAchats\Tables;

use App\Enums\StatutCommandeAchat;
use App\Models\CommandeAchat;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CommandeAchatsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['fournisseur', 'lignes']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('numero')->label('N°')->searchable()->weight('bold'),
                TextColumn::make('date_commande')->label('Date')->date('d/m/Y')->sortable(),
                TextColumn::make('fournisseur.nom')->label('Fournisseur')->searchable(),
                TextColumn::make('montant')
                    ->label('Montant')
                    ->state(fn (CommandeAchat $c) => number_format($c->totalDevise(), 2, ',', ' ').' '.$c->devise)
                    ->alignEnd(),
                TextColumn::make('revient')
                    ->label('Coût de revient')
                    ->state(fn (CommandeAchat $c) => number_format($c->coutDeRevientTotal(), 0, ',', ' ').' KMF')
                    ->alignEnd()
                    ->visible(fn () => auth()->user()?->estAdmin()),
                TextColumn::make('date_livraison_prevue')->label('Arrivée prévue')->date('d/m/Y')->placeholder('—'),
                TextColumn::make('statut')->badge(),
            ])
            ->filters([
                SelectFilter::make('statut')->options(StatutCommandeAchat::class)->multiple(),
                SelectFilter::make('fournisseur_id')->label('Fournisseur')->relationship('fournisseur', 'nom'),
            ])
            ->recordActions([
                Action::make('bon')
                    ->label('Bon de commande')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->iconButton()
                    ->color('gray')
                    ->url(fn (CommandeAchat $c) => route('documents.bon-commande', $c))
                    ->openUrlInNewTab(),
                ViewAction::make()->iconButton(),
                EditAction::make()->iconButton(),
            ]);
    }
}
