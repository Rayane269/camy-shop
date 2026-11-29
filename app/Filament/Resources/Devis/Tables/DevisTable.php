<?php

namespace App\Filament\Resources\Devis\Tables;

use App\Enums\StatutDevis;
use App\Models\Devis;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DevisTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('client'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('numero')->label('N°')->searchable()->weight('bold'),
                TextColumn::make('date_devis')->label('Date')->date('d/m/Y')->sortable(),
                TextColumn::make('client.nom')->label('Client')->searchable(),
                TextColumn::make('objet')->placeholder('—')->limit(40)->searchable(),
                TextColumn::make('total')->numeric(0)->suffix(' KMF')->alignEnd()->sortable(),
                TextColumn::make('statut')->badge(),
                TextColumn::make('valable_jusqu_au')
                    ->label('Validité')
                    ->date('d/m/Y')
                    ->color(fn (Devis $d) => $d->estExpire() ? 'danger' : null)
                    ->description(fn (Devis $d) => $d->estExpire() ? 'Expiré' : null),
            ])
            ->filters([
                SelectFilter::make('statut')->options(StatutDevis::class)->multiple(),
                SelectFilter::make('client_id')->label('Client')->relationship('client', 'nom')->searchable(),
            ])
            ->recordActions([
                Action::make('document')
                    ->label('Imprimer')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->iconButton()
                    ->color('gray')
                    ->url(fn (Devis $d) => route('documents.devis', $d))
                    ->openUrlInNewTab(),
                ViewAction::make()->iconButton(),
                EditAction::make()->iconButton(),
            ]);
    }
}
