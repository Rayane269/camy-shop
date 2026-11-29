<?php

namespace App\Filament\Resources\Clients\RelationManagers;

use App\Models\Acompte;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Historique du compte d'avance du client : versements, avoirs, utilisations, remboursements. */
class AcomptesRelationManager extends RelationManager
{
    protected static string $relationship = 'acomptes';

    protected static ?string $title = 'Acomptes et avoirs';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Aucun acompte')
            ->columns([
                TextColumn::make('numero')->label('N°'),
                TextColumn::make('created_at')->label('Date')->dateTime('d/m/Y H:i'),
                TextColumn::make('type')->badge(),
                TextColumn::make('mode')->placeholder('—'),
                TextColumn::make('commande.numero')->label('Commande')->placeholder('—'),
                TextColumn::make('vente.numero')->label('Vente')->placeholder('—'),
                TextColumn::make('montant')->numeric(0)->suffix(' KMF')->alignEnd()->weight('bold')
                    ->color(fn ($state) => (float) $state >= 0 ? 'success' : 'danger'),
                TextColumn::make('user.name')->label('Par')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                Action::make('recu')->label('Reçu')->icon(Heroicon::OutlinedPrinter)->iconButton()
                    ->visible(fn (Acompte $a) => $a->type->bougeDeLArgent())
                    ->url(fn (Acompte $a) => route('caisse.recu-acompte', $a))->openUrlInNewTab(),
            ]);
    }
}
