<?php

namespace App\Filament\Resources\Produits\RelationManagers;

use App\Filament\Resources\MouvementStocks\Tables\MouvementStocksTable;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

/** Historique des mouvements du produit. */
class MouvementsRelationManager extends RelationManager
{
    protected static string $relationship = 'mouvements';

    protected static ?string $title = 'Historique des mouvements';

    protected $listeners = ['stock-modifie' => '$refresh'];

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return MouvementStocksTable::configure($table, afficherProduit: false);
    }
}
