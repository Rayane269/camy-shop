<?php

namespace App\Services;

use App\Enums\StatutDevis;
use App\Models\Depot;
use App\Models\Devis;
use App\Models\DevisLigne;
use App\Models\SessionCaisse;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Support\Facades\DB;

class DevisService
{
    public function __construct(private CaisseService $caisse) {}

    /**
     * Transforme un devis accepté en facture (vente) : sortie de stock, acompte éventuel, échéance.
     *
     * @param  array<int, array{mode:string, montant:float, reference?:string|null}>  $acomptes
     */
    public function convertirEnFacture(
        Devis $devis,
        User $user,
        Depot $depot,
        array $acomptes = [],
        ?\DateTimeInterface $echeance = null,
        ?SessionCaisse $session = null,
    ): Vente {
        return DB::transaction(function () use ($devis, $user, $depot, $acomptes, $echeance, $session) {
            $devis = Devis::with('lignes', 'client')->whereKey($devis->id)->lockForUpdate()->firstOrFail();

            if ($devis->statut === StatutDevis::Facture || $devis->vente_id) {
                throw new CaisseException("Le devis {$devis->numero} est déjà facturé.");
            }
            if ($devis->statut === StatutDevis::Refuse) {
                throw new CaisseException('Ce devis a été refusé par le client.');
            }
            if ($devis->lignes->isEmpty()) {
                throw new CaisseException('Le devis ne contient aucune ligne.');
            }

            $vente = $this->caisse->facturer(
                $user,
                $devis->client,
                $depot,
                $devis->lignes->map(fn (DevisLigne $l) => [
                    'produit_id' => $l->produit_id,
                    'designation' => $l->designation,
                    'quantite' => (float) $l->quantite,
                    'prix_unitaire' => (float) $l->prix_unitaire,
                ])->all(),
                $acomptes,
                (float) $devis->remise,
                trim("Devis {$devis->numero}".($devis->objet ? " — {$devis->objet}" : '')),
                $echeance,
                $session,
                referenceClient: $devis->reference_client,
            );

            $devis->update(['statut' => StatutDevis::Facture, 'vente_id' => $vente->id]);

            return $vente;
        });
    }

    /** Copie un devis (ex. même installation pour un autre client, ou devis expiré à refaire). */
    public function dupliquer(Devis $devis, User $user): Devis
    {
        return DB::transaction(function () use ($devis, $user) {
            $copie = Devis::create([
                'client_id' => $devis->client_id,
                'user_id' => $user->id,
                'objet' => $devis->objet,
                'statut' => StatutDevis::Brouillon,
                'date_devis' => today(),
                'valable_jusqu_au' => today()->addDays((int) config('boutique.validite_devis', 30)),
                'remise' => $devis->remise,
                'conditions' => $devis->conditions,
            ]);

            foreach ($devis->lignes as $l) {
                $copie->lignes()->create($l->only(['produit_id', 'designation', 'quantite', 'prix_unitaire', 'total', 'ordre']));
            }
            $copie->recalculer();

            return $copie;
        });
    }
}
