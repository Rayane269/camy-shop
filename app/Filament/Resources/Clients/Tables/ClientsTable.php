<?php

namespace App\Filament\Resources\Clients\Tables;

use App\Enums\Ile;
use App\Enums\TypeClient;
use App\Models\Client;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class ClientsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('nom')
            ->columns([
                TextColumn::make('nom')
                    ->searchable()
                    ->sortable()
                    ->description(fn (Client $c) => $c->localite),
                TextColumn::make('telephone')
                    ->label('Téléphone')
                    ->searchable()
                    ->copyable()
                    ->placeholder('—'),
                TextColumn::make('type')->badge(),
                TextColumn::make('ile')->label('Île')->placeholder('—')->toggleable(),
                TextColumn::make('plafond_credit')
                    ->label('Plafond crédit')
                    ->numeric(0)
                    ->suffix(' KMF')
                    ->alignEnd()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Client depuis')
                    ->date('d/m/Y')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')->options(TypeClient::class),
                SelectFilter::make('ile')->label('Île')->options(Ile::class),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make()->iconButton(),
                EditAction::make()->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
