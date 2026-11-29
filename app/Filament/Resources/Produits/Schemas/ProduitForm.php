<?php

namespace App\Filament\Resources\Produits\Schemas;

use App\Enums\TypeProduit;
use App\Enums\Unite;
use App\Models\Categorie;
use App\Models\Depot;
use App\Models\ListeScolaire;
use App\Models\Produit;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class ProduitForm
{
    public static function estLivre(Get $get): bool
    {
        $type = $get('type');

        return ($type instanceof TypeProduit ? $type : TypeProduit::tryFrom((string) $type)) === TypeProduit::Manuel;
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Grid::make(1)->columnSpan(2)->schema([
                    Section::make('Identification')
                        ->columns(2)
                        ->schema([
                            ToggleButtons::make('type')
                                ->label('Famille')
                                ->options(TypeProduit::class)
                                ->default(TypeProduit::Fourniture)
                                ->inline()
                                ->live()
                                ->required()
                                ->columnSpanFull(),
                            TextInput::make('nom')
                                ->label(fn (Get $get) => self::estLivre($get) ? 'Titre' : 'Désignation')
                                ->placeholder(fn (Get $get) => self::estLivre($get) ? 'Ex. Mathématiques CM2 — Collection Diapason' : 'Ex. Cahier 96 pages grands carreaux')
                                ->required()
                                ->maxLength(255)
                                ->columnSpanFull(),
                            TextInput::make('reference')
                                ->label('Référence')
                                ->required()
                                ->unique(ignoreRecord: true)
                                ->default(fn () => Produit::prochaineReference())
                                ->helperText('Code interne imprimé sur l\'étiquette (proposé automatiquement)'),
                            TextInput::make('code_barre')
                                ->label('Code-barre')
                                ->unique(ignoreRecord: true)
                                ->helperText('Scanner le code avec la douchette. Sans code-barre : imprimez une étiquette.'),
                            Select::make('categorie_id')
                                ->label('Catégorie')
                                ->options(fn () => Categorie::with('parent')->get()
                                    ->sortBy('nom_complet')
                                    ->mapWithKeys(fn (Categorie $c) => [$c->id => $c->nom_complet]))
                                ->searchable(),
                            Select::make('marque_id')
                                ->label('Marque')
                                ->relationship('marque', 'nom')
                                ->searchable()
                                ->preload()
                                ->hidden(fn (Get $get) => self::estLivre($get))
                                ->createOptionForm([
                                    TextInput::make('nom')->required()->unique('marques', 'nom'),
                                ]),
                            Select::make('unite')
                                ->label('Unité de vente')
                                ->options(Unite::class)
                                ->default(Unite::Piece)
                                ->helperText('Le stock se compte dans cette unité. Paquets, rames et cartons : onglet « Conditionnements ».')
                                ->required(),
                            Textarea::make('description')
                                ->rows(2)
                                ->columnSpanFull(),
                        ]),

                    Section::make('Livre / manuel')
                        ->description('Recherche à la caisse par ISBN, titre ou auteur')
                        ->columns(2)
                        ->visible(fn (Get $get) => self::estLivre($get))
                        ->schema([
                            TextInput::make('isbn')
                                ->label('ISBN')
                                ->maxLength(20)
                                ->helperText('Au dos du livre, 13 chiffres (les tirets sont retirés)')
                                ->dehydrateStateUsing(fn (?string $state) => $state ? strtoupper(preg_replace('/[^0-9X]/i', '', $state)) : null),
                            TextInput::make('auteur')->maxLength(255),
                            TextInput::make('editeur')
                                ->label('Éditeur')
                                ->maxLength(255)
                                ->datalist(fn () => Produit::whereNotNull('editeur')->distinct()->orderBy('editeur')->pluck('editeur')->all()),
                            TextInput::make('annee_edition')
                                ->label('Année d\'édition')
                                ->helperText('Les écoles demandent souvent une édition précise')
                                ->numeric()
                                ->minValue(1900)
                                ->maxValue(2100),
                        ]),

                    Section::make('Classe et matière')
                        ->description('Pour retrouver vite un article à la rentrée et composer les listes scolaires')
                        ->columns(2)
                        ->collapsible()
                        ->schema([
                            TextInput::make('niveau')
                                ->label('Niveau / classe')
                                ->placeholder('CM2, 6e, Terminale D…')
                                ->datalist(ListeScolaire::NIVEAUX),
                            TextInput::make('matiere')
                                ->label('Matière')
                                ->placeholder('Français, Mathématiques, Arabe…')
                                ->datalist(fn () => Produit::whereNotNull('matiere')->distinct()->orderBy('matiere')->pluck('matiere')->all()),
                        ]),
                ]),

                Grid::make(1)->columnSpan(1)->schema([
                    Section::make('Prix (KMF)')
                        ->schema([
                            TextInput::make('prix_vente')
                                ->label('Prix détail')
                                ->numeric()
                                ->minValue(0)
                                ->required()
                                ->suffix('KMF'),
                            TextInput::make('prix_gros')
                                ->label('Prix gros')
                                ->helperText('Toujours appliqué aux écoles et revendeurs (optionnel)')
                                ->numeric()
                                ->minValue(0)
                                ->lte('prix_vente')
                                ->live(onBlur: true)
                                ->suffix('KMF'),
                            TextInput::make('qte_gros')
                                ->label('Prix gros pour tous à partir de')
                                ->helperText('Ex. 12 : un parent qui prend 12 cahiers paie le prix gros. Vide = jamais.')
                                ->numeric()
                                ->minValue(1)
                                ->suffix('unités')
                                ->visible(fn (Get $get) => filled($get('prix_gros'))),
                            TextInput::make('prix_achat')
                                ->label('Prix d\'achat moyen (CUMP)')
                                ->helperText('Calculé automatiquement à chaque entrée de stock')
                                ->numeric()
                                ->suffix('KMF')
                                ->disabled()
                                ->dehydrated(false)
                                ->visibleOn('edit'),
                        ]),

                    Section::make('Stock')
                        ->schema([
                            TextInput::make('seuil_alerte')
                                ->label('Seuil d\'alerte')
                                ->helperText('Alerte quand le stock total descend à ce niveau (pensez à la rentrée)')
                                ->numeric()
                                ->minValue(0)
                                ->default(0),
                            Toggle::make('actif')
                                ->default(true),
                        ]),

                    Section::make('Stock initial')
                        ->description('Optionnel : quantité déjà en magasin')
                        ->visibleOn('create')
                        ->schema([
                            Select::make('stock_initial_depot_id')
                                ->label('Dépôt')
                                ->options(fn () => Depot::where('actif', true)->pluck('nom', 'id'))
                                ->default(fn () => Depot::principal()?->id),
                            TextInput::make('stock_initial_quantite')
                                ->label('Quantité')
                                ->numeric()
                                ->minValue(0),
                            TextInput::make('stock_initial_cout')
                                ->label('Coût d\'achat unitaire')
                                ->numeric()
                                ->minValue(0)
                                ->suffix('KMF')
                                ->required(fn (Get $get) => filled($get('stock_initial_quantite'))),
                        ]),

                    Section::make(fn (Get $get) => self::estLivre($get) ? 'Couverture' : 'Photo')
                        ->collapsible()
                        ->schema([
                            FileUpload::make('image')
                                ->hiddenLabel()
                                ->image()
                                ->disk('public')
                                ->directory('produits')
                                ->imageEditor(),
                        ]),
                ]),
            ]);
    }
}
