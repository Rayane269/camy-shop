<?php

namespace App\Filament\Resources\Produits\RelationManagers;

use App\Models\Conditionnement;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

/**
 * Paquets, rames, cartons d'un article : scannés à la caisse, ils ajoutent le conditionnement
 * à son prix (souvent moins cher que les unités séparées) et sortent quantité × contenu du stock.
 */
class ConditionnementsRelationManager extends RelationManager
{
    protected static string $relationship = 'conditionnements';

    protected static ?string $title = 'Conditionnements';

    protected static ?string $modelLabel = 'conditionnement';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('nom')
                ->required()
                ->maxLength(60)
                ->placeholder('Paquet de 10, Rame de 500, Carton de 50…'),
            TextInput::make('quantite')
                ->label('Nombre d\'unités dedans')
                ->required()
                ->numeric()
                ->minValue(2)
                ->suffix(fn () => mb_strtolower($this->getOwnerRecord()->unite->label()).'(s)'),
            TextInput::make('code_barre')
                ->label('Code-barre du paquet / carton')
                ->helperText('Souvent différent de celui de l\'unité. Vide : imprimez une étiquette.')
                ->unique(ignoreRecord: true)
                ->rule(fn () => (new Unique('produits', 'code_barre'))),
            TextInput::make('prix_vente')
                ->label('Prix détail du conditionnement')
                ->required()
                ->numeric()
                ->minValue(0)
                ->suffix('KMF')
                ->helperText(fn () => 'À l\'unité : '.number_format((float) $this->getOwnerRecord()->prix_vente, 0, ',', ' ').' KMF'),
            TextInput::make('prix_gros')
                ->label('Prix gros (écoles, revendeurs)')
                ->numeric()
                ->minValue(0)
                ->suffix('KMF'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('nom')
            ->paginated(false)
            ->defaultSort('quantite')
            ->emptyStateHeading('Vendu uniquement à l\'unité')
            ->emptyStateDescription('Ajoutez « Paquet de 10 », « Rame », « Carton »… pour les vendre en un scan.')
            ->columns([
                TextColumn::make('nom'),
                TextColumn::make('quantite')->label('Contenu')->numeric(maxDecimalPlaces: 3)->suffix(' u.'),
                TextColumn::make('code_barre')->label('Code-barre')->placeholder('—')->copyable(),
                TextColumn::make('prix_vente')->label('Prix détail')->numeric(0)->suffix(' KMF')
                    ->description(fn (Conditionnement $c) => 'soit '.number_format((float) $c->prix_vente / max(1, (float) $c->quantite), 0, ',', ' ').' KMF / u.'),
                TextColumn::make('prix_gros')->label('Prix gros')->numeric(0)->suffix(' KMF')->placeholder('—'),
            ])
            ->headerActions([
                CreateAction::make()->label('Ajouter un conditionnement'),
            ])
            ->recordActions([
                Action::make('etiquette')
                    ->label('Étiquettes')
                    ->icon(Heroicon::OutlinedQrCode)
                    ->color('gray')
                    ->url(fn (Conditionnement $c) => route('documents.etiquettes', ['conditionnements' => $c->id]))
                    ->openUrlInNewTab(),
                EditAction::make()->iconButton(),
                DeleteAction::make()->iconButton(),
            ]);
    }
}
