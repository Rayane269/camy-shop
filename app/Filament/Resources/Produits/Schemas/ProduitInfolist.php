<?php

namespace App\Filament\Resources\Produits\Schemas;

use App\Models\Produit;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProduitInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Produit')
                    ->columnSpan(2)
                    ->columns(3)
                    ->schema([
                        TextEntry::make('nom')->columnSpanFull()->weight('bold')->size('lg'),
                        TextEntry::make('reference')->label('Référence')->copyable(),
                        TextEntry::make('code_barre')->label('Code-barre')->placeholder('—')->copyable(),
                        TextEntry::make('type')->label('Famille')->badge(),
                        TextEntry::make('unite')->label('Unité')->badge()->color('gray'),
                        TextEntry::make('categorie.nom_complet')->label('Catégorie')->placeholder('—'),
                        TextEntry::make('marque.nom')->label('Marque')->placeholder('—'),
                        TextEntry::make('isbn')->label('ISBN')->placeholder('—')->copyable()->visible(fn (Produit $p) => filled($p->isbn)),
                        TextEntry::make('auteur')->placeholder('—')->visible(fn (Produit $p) => filled($p->auteur)),
                        TextEntry::make('editeur')->label('Éditeur')->placeholder('—')->visible(fn (Produit $p) => filled($p->editeur)),
                        TextEntry::make('annee_edition')->label('Édition')->visible(fn (Produit $p) => filled($p->annee_edition)),
                        TextEntry::make('niveau')->label('Niveau')->placeholder('—'),
                        TextEntry::make('matiere')->label('Matière')->placeholder('—'),
                        TextEntry::make('description')->placeholder('—')->columnSpanFull(),
                    ]),
                Section::make('Prix et stock')
                    ->columnSpan(1)
                    ->schema([
                        ImageEntry::make('image')->hiddenLabel()->disk('public')->visible(fn (Produit $p) => filled($p->image)),
                        TextEntry::make('prix_vente')->label('Prix détail')->numeric(0)->suffix(' KMF')->weight('bold'),
                        TextEntry::make('prix_gros')->label('Prix gros')->numeric(0)->suffix(' KMF')->placeholder('—')
                            ->helperText(fn (Produit $p) => (float) $p->qte_gros > 0 ? 'Pour tous à partir de '.rtrim(rtrim(number_format((float) $p->qte_gros, 3, ',', ' '), '0'), ',').' unités' : 'Écoles et revendeurs'),
                        TextEntry::make('prix_achat')->label('Prix d\'achat moyen (CUMP)')->numeric(0)->suffix(' KMF'),
                        TextEntry::make('marge')->label('Marge')->suffix(' %')->placeholder('—'),
                        TextEntry::make('stock_total')
                            ->label('Stock total')
                            ->state(fn (Produit $p) => $p->stockTotal())
                            ->numeric(maxDecimalPlaces: 3)
                            ->badge()
                            ->color(fn (Produit $p) => $p->stockTotal() <= (float) $p->seuil_alerte ? 'danger' : 'success'),
                        TextEntry::make('seuil_alerte')->label('Seuil d\'alerte')->numeric(maxDecimalPlaces: 3),
                    ]),
            ]);
    }
}
