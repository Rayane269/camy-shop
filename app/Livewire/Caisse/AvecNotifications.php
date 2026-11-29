<?php

namespace App\Livewire\Caisse;

use App\Models\Acompte;
use App\Models\Vente;
use App\Services\Impression\ImpressionException;
use App\Services\Impression\ImprimanteTicket;
use InvalidArgumentException;
use RuntimeException;

/** Notifications « toast » et exécution sûre des opérations métier dans l'espace caisse. */
trait AvecNotifications
{
    protected function succes(string $message, ?string $titre = null): void
    {
        $this->dispatch('toast', type: 'succes', message: $message, titre: $titre);
    }

    protected function erreur(string $message, ?string $titre = null): void
    {
        $this->dispatch('toast', type: 'erreur', message: $message, titre: $titre);
    }

    /** Exécute une opération ; en cas de refus métier, affiche le message au lieu d'une page d'erreur. */
    protected function executer(callable $operation): mixed
    {
        try {
            return $operation();
        } catch (InvalidArgumentException|RuntimeException $e) {
            $this->erreur($e->getMessage());
            $this->dispatch('bip', type: 'erreur');

            return null;
        }
    }

    /**
     * Ticket de vente : impression directe sur l'Epson (ESC/POS) si elle est configurée,
     * sinon (ou si l'imprimante ne répond pas) impression par le navigateur.
     */
    protected function imprimerVente(Vente|int $vente, bool $ouvrirTiroir = false): void
    {
        $vente = $vente instanceof Vente ? $vente : Vente::findOrFail($vente);
        $this->imprimerOuNavigateur(fn (ImprimanteTicket $i) => $i->imprimerVente($vente, $ouvrirTiroir), route('caisse.ticket', $vente));
    }

    /** Reçu d'acompte remis au client (réservation, colis de rentrée). */
    protected function imprimerAcompte(Acompte $acompte, bool $ouvrirTiroir = false): void
    {
        $this->imprimerOuNavigateur(fn (ImprimanteTicket $i) => $i->imprimerAcompte($acompte, $ouvrirTiroir), route('caisse.recu-acompte', $acompte));
    }

    private function imprimerOuNavigateur(callable $direct, string $urlNavigateur): void
    {
        $imprimante = app(ImprimanteTicket::class);

        if ($imprimante->estActive()) {
            try {
                $direct($imprimante);

                return;
            } catch (ImpressionException $e) {
                $this->erreur($e->getMessage().' — impression par le navigateur à la place.', 'Imprimante');
            }
        }

        $this->dispatch('imprimer', url: $urlNavigateur);
    }
}
