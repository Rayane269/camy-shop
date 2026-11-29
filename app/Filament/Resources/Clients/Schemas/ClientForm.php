<?php

namespace App\Filament\Resources\Clients\Schemas;

use App\Enums\Ile;
use App\Enums\TypeClient;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class ClientForm
{
    private static function estOrganisation(Get $get): bool
    {
        $type = $get('type');
        $type = $type instanceof TypeClient ? $type : TypeClient::tryFrom((string) $type);

        return (bool) $type?->surFacture();
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Client')
                    ->columns(2)
                    ->schema([
                        ToggleButtons::make('type')
                            ->options(TypeClient::class)
                            ->default(TypeClient::Particulier)
                            ->inline()
                            ->live()
                            ->required()
                            ->columnSpanFull(),
                        TextInput::make('nom')
                            ->label(fn (Get $get) => self::estOrganisation($get) ? 'Nom de l\'établissement' : 'Nom et prénom')
                            ->helperText(fn (Get $get) => self::estOrganisation($get) ? 'Ex. Ministère de l\'Éducation — DAF, École Fundi Abdoulhamid, Librairie Al-Kamar (Mutsamudu)' : null)
                            ->required(),
                        TextInput::make('telephone')
                            ->label('Téléphone / WhatsApp')
                            ->tel()
                            ->placeholder('+269 3xx xx xx')
                            ->unique(ignoreRecord: true),
                        TextInput::make('email')->email(),
                        TextInput::make('contact')
                            ->label('Personne à contacter')
                            ->placeholder('Intendant, comptable, directeur…')
                            ->visible(fn (Get $get) => self::estOrganisation($get)),
                        TextInput::make('nif')
                            ->label('NIF')
                            ->visible(fn (Get $get) => self::estOrganisation($get)),
                    ]),
                Section::make('Localisation')
                    ->columns(2)
                    ->schema([
                        Select::make('ile')->label('Île')->options(Ile::class)->default(Ile::Ngazidja),
                        TextInput::make('localite')->label('Ville / village'),
                        Textarea::make('adresse')->label('Adresse, repères')->rows(2)->columnSpanFull(),
                    ]),
                Section::make('Crédit et notes')
                    ->columns(2)
                    ->schema([
                        TextInput::make('plafond_credit')
                            ->label('Plafond de crédit')
                            ->helperText('Ventes à la caisse : 0 = pas de crédit. Au bureau, les factures sur bon de commande peuvent dépasser ce plafond.')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->suffix('KMF')
                            ->visible(fn () => auth()->user()?->estAdmin()),
                        Textarea::make('notes')->rows(3)->columnSpanFull(),
                    ]),
            ]);
    }
}
