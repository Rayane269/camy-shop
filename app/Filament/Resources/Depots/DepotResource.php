<?php

namespace App\Filament\Resources\Depots;

use App\Filament\Resources\Depots\Pages\ManageDepots;
use App\Models\Depot;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class DepotResource extends Resource
{
    protected static ?string $model = Depot::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = 'Stock';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'dépôt';

    public static function canAccess(): bool
    {
        return auth()->user()?->estAdmin() ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('nom')->required(),
            TextInput::make('code')->required()->maxLength(20)->unique(ignoreRecord: true)->helperText('Ex. MAG, RES'),
            TextInput::make('adresse')->columnSpanFull(),
            Toggle::make('principal')->helperText('Dépôt utilisé par défaut à la caisse'),
            Toggle::make('actif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->badge(),
                TextColumn::make('nom')->searchable(),
                TextColumn::make('adresse')->placeholder('—'),
                IconColumn::make('principal')->boolean(),
                IconColumn::make('actif')->boolean(),
            ])
            // Pas de suppression : un dépôt a un historique de mouvements. On le désactive.
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDepots::route('/')];
    }
}
