<?php

namespace App\Services;

use App\Enums\ModePaiement;
use App\Enums\TypeAcompte;
use App\Models\Acompte;
use App\Models\Client;
use App\Models\CommandeClient;
use App\Models\SessionCaisse;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Compte d'avance des clients : versements (réservation de manuels, colis de rentrée), avoirs (retours),
 * utilisation sur une vente, remboursement. L'argent réel entre ou sort au versement / remboursement ;
 * l'utilisation sur une vente ne recompte pas cet argent (mode de paiement « Acompte / avoir »).
 */
class AcompteService
{
    public function verser(
        Client $client,
        float $montant,
        ModePaiement $mode,
        User $user,
        ?SessionCaisse $session = null,
        ?CommandeClient $commande = null,
        ?string $reference = null,
    ): Acompte {
        $montant = round($montant);
        $this->verifierClient($client);

        if ($montant <= 0) {
            throw new CaisseException('Le montant de l\'acompte doit être supérieur à zéro.');
        }
        if (! $mode->estArgent()) {
            throw new CaisseException('Choisissez comment le client paie son acompte (espèces, MVola…).');
        }
        $this->verifierCaisse($mode, $session);
        if ($commande && ! $commande->statut->ouverte()) {
            throw new CaisseException("La commande {$commande->numero} est {$commande->statut->label()}.");
        }

        return Acompte::create([
            'client_id' => $client->id,
            'commande_client_id' => $commande?->id,
            'session_caisse_id' => $session?->id,
            'user_id' => $user->id,
            'type' => TypeAcompte::Versement,
            'mode' => $mode,
            'montant' => $montant,
            'reference' => filled($reference) ? trim($reference) : null,
        ]);
    }

    /** Rend au client tout ou partie de son solde (commande annulée, trop-perçu). */
    public function rembourser(Client $client, float $montant, ModePaiement $mode, User $user, ?SessionCaisse $session = null): Acompte
    {
        return DB::transaction(function () use ($client, $montant, $mode, $user, $session) {
            $client = Client::whereKey($client->id)->lockForUpdate()->firstOrFail();
            $montant = round($montant);

            if ($montant <= 0) {
                throw new CaisseException('Le montant doit être supérieur à zéro.');
            }
            if (! $mode->estArgent()) {
                throw new CaisseException('Choisissez comment rendre l\'argent (espèces, MVola…).');
            }
            if ($montant > $client->soldeAcompte() + 0.009) {
                throw new CaisseException('Le client n\'a que '.number_format($client->soldeAcompte(), 0, ',', ' ').' KMF d\'acompte.');
            }
            $this->verifierCaisse($mode, $session);
            if ($mode === ModePaiement::Especes && $montant > $session->especesAttendues()) {
                throw new CaisseException('Pas assez d\'espèces dans la caisse pour rembourser.');
            }

            return Acompte::create([
                'client_id' => $client->id,
                'session_caisse_id' => $session?->id,
                'user_id' => $user->id,
                'type' => TypeAcompte::Remboursement,
                'mode' => $mode,
                'montant' => -$montant,
            ]);
        });
    }

    /**
     * Utilisation du solde pour régler une vente (appelé par CaisseService dans sa transaction).
     * Le client est verrouillé : deux caisses ne peuvent pas dépenser le même acompte.
     */
    public function utiliser(Client $client, float $montant, int $venteId, User $user, ?SessionCaisse $session = null, ?CommandeClient $commande = null): Acompte
    {
        $client = Client::whereKey($client->id)->lockForUpdate()->firstOrFail();
        $this->verifierClient($client);
        $solde = $client->soldeAcompte();

        if (round($montant) > $solde + 0.009) {
            throw new CaisseException("Acompte insuffisant pour {$client->nom} : solde ".number_format($solde, 0, ',', ' ').' KMF.');
        }

        return Acompte::create([
            'client_id' => $client->id,
            'commande_client_id' => $commande?->id,
            'vente_id' => $venteId,
            'session_caisse_id' => $session?->id,
            'user_id' => $user->id,
            'type' => TypeAcompte::Utilisation,
            'montant' => -round($montant),
        ]);
    }

    /** Retour remboursé « en avoir » : le montant est crédité sur le compte du client (appelé par CaisseService). */
    public function crediterAvoir(Client $client, float $montant, int $retourId, User $user, ?SessionCaisse $session = null): Acompte
    {
        $this->verifierClient($client);

        return Acompte::create([
            'client_id' => $client->id,
            'retour_id' => $retourId,
            'session_caisse_id' => $session?->id,
            'user_id' => $user->id,
            'type' => TypeAcompte::Avoir,
            'montant' => round($montant),
        ]);
    }

    private function verifierClient(Client $client): void
    {
        if ($client->estComptoir()) {
            throw new CaisseException('Acompte ou avoir : choisissez un client enregistré (nom et téléphone).');
        }
    }

    private function verifierCaisse(ModePaiement $mode, ?SessionCaisse $session): void
    {
        if ($session && ! $session->fresh()?->estOuverte()) {
            throw new CaisseException('La caisse est fermée. Ouvrez une nouvelle session.');
        }
        if ($mode === ModePaiement::Especes && (! $session || ! $session->fresh()?->estOuverte())) {
            throw new CaisseException('Les espèces doivent être encaissées dans une caisse ouverte.');
        }
    }
}
