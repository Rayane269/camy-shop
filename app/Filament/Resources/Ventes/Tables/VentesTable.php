<?php

namespace App\Filament\Resources\Ventes\Tables;

use App\Models\Vente;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class VentesTable
{
    public static function statutCouleur(string $statut): string
    {
        return match ($statut) {
            'Payée' => 'success',
            'Partielle', 'À crédit' => 'warning',
            default => 'gray',
        };
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['client', 'user']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('numero')->label('N°')->searchable()->weight('bold'),
                TextColumn::make('created_at')->label('Date')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('client.nom')->label('Client')->searchable(),
                TextColumn::make('total')
                    ->numeric(0)->suffix(' KMF')->alignEnd()->sortable()
                    ->summarize(Sum::make()->label('Total')->numeric(0)->suffix(' KMF')),
                TextColumn::make('reste_du')
                    ->label('Reste dû')
                    ->state(fn (Vente $v) => $v->resteDu())
                    ->numeric(0)->suffix(' KMF')->alignEnd()
                    ->color(fn ($state) => $state > 0 ? 'danger' : 'gray')
                    ->formatStateUsing(fn ($state) => $state > 0 ? number_format($state, 0, ',', ' ').' KMF' : '—'),
                TextColumn::make('statut')->badge()->color(fn (string $state) => static::statutCouleur($state)),
                TextColumn::make('date_echeance')
                    ->label('Échéance')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->color(fn (Vente $v) => $v->enRetard() ? 'danger' : null)
                    ->description(fn (Vente $v) => $v->enRetard() ? 'En retard' : null)
                    ->toggleable(),
                TextColumn::make('origine')
                    ->state(fn (Vente $v) => $v->estFactureBureau() ? 'Bureau' : 'Caisse')
                    ->badge()
                    ->color(fn (string $state) => $state === 'Bureau' ? 'info' : 'gray')
                    ->toggleable(),
                TextColumn::make('user.name')->label('Caissier')->toggleable(),
            ])
            ->filters([
                Filter::make('periode')
                    ->schema([
                        DatePicker::make('du')->label('Du')->default(now()->startOfMonth()),
                        DatePicker::make('au')->label('Au'),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['du'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['au'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
                Filter::make('en_retard')
                    ->label('Échéance dépassée')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->aCredit()->whereDate('date_echeance', '<', today())),
                Filter::make('a_credit')
                    ->label('Avec reste à payer')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->aCredit()),
                SelectFilter::make('client_id')
                    ->label('Client')
                    ->relationship('client', 'nom')
                    ->searchable(),
                SelectFilter::make('user_id')
                    ->label('Caissier')
                    ->relationship('user', 'name'),
            ])
            ->recordActions([
                Action::make('facture')
                    ->label('Facture')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->color('gray')
                    ->iconButton()
                    ->url(fn (Vente $v) => route('documents.facture', $v))
                    ->openUrlInNewTab(),
                Action::make('ticket')
                    ->label('Ticket')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->iconButton()
                    ->url(fn (Vente $v) => route('caisse.ticket', $v))
                    ->openUrlInNewTab(),
                ViewAction::make()->iconButton(),
            ]);
    }
}
