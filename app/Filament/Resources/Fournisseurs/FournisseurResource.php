<?php

namespace App\Filament\Resources\Fournisseurs;

use App\Filament\Resources\CommandeAchats\Schemas\CommandeAchatForm;
use App\Filament\Resources\Fournisseurs\Pages\ManageFournisseurs;
use App\Models\Fournisseur;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class FournisseurResource extends Resource
{
    protected static ?string $model = Fournisseur::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'Achats';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return auth()->user()?->peutGererStock() ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nom')->required(),
            TextInput::make('pays'),
            TextInput::make('contact')->label('Personne à contacter'),
            TextInput::make('telephone')->label('Téléphone / WhatsApp')->tel(),
            TextInput::make('email')->email(),
            Select::make('devise')
                ->options(CommandeAchatForm::DEVISES)
                ->default('KMF')
                ->required(),
            Textarea::make('adresse')->rows(2)->columnSpanFull(),
            Textarea::make('notes')->rows(3)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('nom')
            ->columns([
                TextColumn::make('nom')->searchable()->sortable(),
                TextColumn::make('pays')->placeholder('—')->sortable(),
                TextColumn::make('contact')->placeholder('—'),
                TextColumn::make('telephone')->label('Téléphone')->placeholder('—')->copyable(),
                TextColumn::make('devise')->badge()->color('gray'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageFournisseurs::route('/')];
    }
}
