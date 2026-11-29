<?php

namespace App\Filament\Resources\Clients\Schemas;

use App\Models\Client;
use App\Models\MessageEnvoye;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ClientInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('nom')->weight('bold')->size('lg'),
                        TextEntry::make('type')->badge(),
                        TextEntry::make('telephone')->label('Téléphone')->placeholder('—')->copyable(),
                        TextEntry::make('email')->placeholder('—'),
                        TextEntry::make('ile')->label('Île')->placeholder('—'),
                        TextEntry::make('localite')->label('Ville / village')->placeholder('—'),
                        TextEntry::make('adresse')->placeholder('—')->columnSpanFull(),
                        TextEntry::make('contact')->label('Personne à contacter')->placeholder('—'),
                        TextEntry::make('nif')->label('NIF')->placeholder('—'),
                        TextEntry::make('plafond_credit')->label('Plafond de crédit')->numeric(0)->suffix(' KMF'),
                        TextEntry::make('encours')->label('Doit à la librairie')
                            ->state(fn (Client $record) => number_format($record->encoursCredit(), 0, ',', ' ').' KMF')
                            ->color(fn (Client $record) => $record->encoursCredit() > 0 ? 'danger' : null)->weight('bold'),
                        TextEntry::make('acompte')->label('Acompte / avoir disponible')
                            ->state(fn (Client $record) => number_format($record->soldeAcompte(), 0, ',', ' ').' KMF')
                            ->color(fn (Client $record) => $record->soldeAcompte() > 0 ? 'success' : null)->weight('bold'),
                        TextEntry::make('created_at')->label('Client depuis')->date('d/m/Y'),
                        TextEntry::make('notes')->placeholder('—')->columnSpanFull(),
                    ]),
                Section::make('Messages envoyés')
                    ->columnSpanFull()
                    ->collapsible()
                    ->visible(fn (Client $record) => $record->messages()->exists())
                    ->schema([
                        RepeatableEntry::make('messages_recents')->hiddenLabel()
                            ->state(fn (Client $record) => $record->messages()->with('user')->latest()->limit(15)->get())
                            ->table([TableColumn::make('Date'), TableColumn::make('Message'), TableColumn::make('Par')])
                            ->schema([
                                TextEntry::make('created_at')->dateTime('d/m/Y H:i'),
                                TextEntry::make('texte')->formatStateUsing(fn ($state, MessageEnvoye $record) => $record->libelleModele())
                                    ->tooltip(fn (MessageEnvoye $record) => $record->texte)->badge()->color('success'),
                                TextEntry::make('user.name'),
                            ]),
                    ]),
            ]);
    }
}
