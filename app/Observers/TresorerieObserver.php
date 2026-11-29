<?php

namespace App\Observers;

use App\Models\Acompte;
use App\Models\Paiement;
use App\Models\Retour;
use App\Models\SessionCaisse;
use App\Services\TresorerieService;

/** Inscrit automatiquement l'argent des ventes, des retours, des acomptes et des clôtures dans la trésorerie. */
class TresorerieObserver
{
    public function created(Paiement|Retour|SessionCaisse|Acompte $modele): void
    {
        $service = app(TresorerieService::class);
        match (true) {
            $modele instanceof Paiement => $service->depuisPaiement($modele),
            $modele instanceof Retour => $service->depuisRetour($modele),
            $modele instanceof Acompte => $service->depuisAcompte($modele),
            default => null,
        };
    }

    public function updated(Paiement|Retour|SessionCaisse|Acompte $modele): void
    {
        if ($modele instanceof SessionCaisse && $modele->wasChanged('fermee_le')) {
            app(TresorerieService::class)->depuisCloture($modele);
        }
    }
}
