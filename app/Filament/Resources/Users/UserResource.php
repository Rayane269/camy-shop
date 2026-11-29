<?php

namespace App\Filament\Resources\Users;

use App\Enums\Role;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $modelLabel = 'utilisateur';

    public static function canAccess(): bool
    {
        return auth()->user()?->estAdmin() ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nom')->required(),
            TextInput::make('email')->email()->required()->unique(ignoreRecord: true),
            TextInput::make('telephone')->tel(),
            Select::make('role')
                ->label('Rôle')
                ->options(Role::class)
                ->required()
                // Seul un administrateur peut nommer un autre administrateur
                ->disableOptionWhen(fn (string $value) => $value === Role::Admin->value && auth()->user()->role !== Role::Admin),
            TextInput::make('password')
                ->label('Mot de passe')
                ->password()
                ->revealable()
                ->minLength(8)
                ->required(fn (string $operation) => $operation === 'create')
                ->dehydrated(fn (?string $state) => filled($state))
                ->helperText(fn (string $operation) => $operation === 'edit' ? 'Laisser vide pour ne pas changer' : null),
            Toggle::make('actif')
                ->default(true)
                ->helperText('Un utilisateur inactif ne peut plus se connecter'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nom')->searchable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('role')->label('Rôle')->badge(),
                TextColumn::make('telephone')->placeholder('—'),
                IconColumn::make('actif')->boolean(),
            ])
            // Pas de suppression (traçabilité des ventes et mouvements) : désactiver le compte.
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageUsers::route('/')];
    }
}
