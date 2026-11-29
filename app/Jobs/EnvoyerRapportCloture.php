<?php

namespace App\Jobs;

use App\Mail\RapportCloture;
use App\Models\SessionCaisse;
use DateTime;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/**
 * Envoi du rapport de clôture au patron.
 * Le magasin n'a pas toujours internet : en cas d'échec, Laravel réessaie automatiquement
 * (toutes les 5 min puis toutes les 30 min) pendant 7 jours. Il faut un « queue worker » actif.
 */
class EnvoyerRapportCloture implements ShouldQueue
{
    use Queueable;

    public function __construct(public SessionCaisse $session) {}

    public function retryUntil(): DateTime
    {
        return now()->addDays(7)->toDateTime();
    }

    /** @return int[] secondes d'attente entre les tentatives */
    public function backoff(): array
    {
        return [60, 300, 300, 900, 1800];
    }

    public function handle(): void
    {
        $destinataire = config('boutique.email_rapport');

        if (! $destinataire) {
            return; // email non configuré : le rapport reste consultable dans l'application
        }

        Mail::to($destinataire)->send(new RapportCloture($this->session));
    }
}
