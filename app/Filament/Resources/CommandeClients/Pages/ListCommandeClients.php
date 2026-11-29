<?php

namespace App\Filament\Resources\CommandeClients\Pages;

use App\Filament\Resources\CommandeClients\CommandeClientResource;
use Filament\Resources\Pages\ListRecords;

class ListCommandeClients extends ListRecords
{
    protected static string $resource = CommandeClientResource::class;

    public function getSubheading(): ?string
    {
        return 'Les commandes se créent à la caisse (« Réserver / commande avec acompte ») ou depuis une liste scolaire (« Commande de colis »).';
    }
}
