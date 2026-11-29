<?php

namespace App\Filament\Resources\Produits\Pages;

use App\Enums\TypeMouvement;
use App\Filament\Resources\Produits\ProduitResource;
use App\Models\Depot;
use App\Services\StockService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Arr;

class CreateProduit extends CreateRecord
{
    protected static string $resource = ProduitResource::class;

    private array $stockInitial = [];

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->stockInitial = Arr::only($data, ['stock_initial_depot_id', 'stock_initial_quantite', 'stock_initial_cout']);

        return Arr::except($data, array_keys($this->stockInitial));
    }

    protected function afterCreate(): void
    {
        $quantite = (float) ($this->stockInitial['stock_initial_quantite'] ?? 0);
        $depot = Depot::find($this->stockInitial['stock_initial_depot_id'] ?? null);

        if ($quantite > 0 && $depot) {
            app(StockService::class)->mouvement(
                $this->record,
                $depot,
                TypeMouvement::Entree,
                $quantite,
                (float) $this->stockInitial['stock_initial_cout'],
                'Stock initial',
            );
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record]);
    }
}
