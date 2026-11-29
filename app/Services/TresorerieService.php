<?php

namespace App\Services;

use App\Enums\CategorieOperation;
use App\Enums\StatutCommandeAchat;
use App\Models\Acompte;
use App\Models\CommandeAchat;
use App\Models\CompteTresorerie;
use App\Models\OperationTresorerie;
use App\Models\Paiement;
use App\Models\Retour;
use App\Models\SessionCaisse;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Seul point d'entrée pour l'argent : chaque entrée/sortie est une opération sur un compte.
 * Les ventes, remboursements et écarts de clôture s'enregistrent automatiquement (voir les observateurs).
 */
class TresorerieService
{
    // ================================================================ automatiques

    public function depuisPaiement(Paiement $paiement): ?OperationTresorerie
    {
        // Paiement par acompte / avoir : l'argent est entré au versement (voir depuisAcompte)
        if ($this->dejaEnregistre($paiement) || (float) $paiement->montant == 0.0 || ! $paiement->mode->estArgent()) {
            return null;
        }
        $paiement->loadMissing('vente.client');
        $vente = $paiement->vente;

        return $this->creer([
            'compte_id' => CompteTresorerie::pourMode($paiement->mode)->id,
            'date_operation' => $paiement->created_at ?? now(),
            'montant' => (float) $paiement->montant,
            'categorie' => CategorieOperation::Encaissement,
            'libelle' => trim('Vente '.$vente?->numero.' — '.$vente?->client?->nom, ' —'),
            'reference' => $paiement->reference,
            'source_type' => Paiement::class,
            'source_id' => $paiement->id,
            'user_id' => $paiement->user_id,
        ]);
    }

    public function depuisRetour(Retour $retour): ?OperationTresorerie
    {
        if ($this->dejaEnregistre($retour) || (float) $retour->montant_rembourse <= 0 || ! $retour->mode_remboursement
            || ! $retour->mode_remboursement->estArgent()) {
            return null; // remboursé en avoir : rien ne sort de la caisse
        }
        $retour->loadMissing('vente');

        return $this->creer([
            'compte_id' => CompteTresorerie::pourMode($retour->mode_remboursement)->id,
            'date_operation' => $retour->created_at ?? now(),
            'montant' => -(float) $retour->montant_rembourse,
            'categorie' => CategorieOperation::Remboursement,
            'libelle' => 'Retour '.$retour->numero.' (vente '.$retour->vente?->numero.')',
            'source_type' => Retour::class,
            'source_id' => $retour->id,
            'user_id' => $retour->user_id,
        ]);
    }

    /** Versement d'acompte (entrée d'argent) ou remboursement d'acompte (sortie). Utilisations et avoirs : rien. */
    public function depuisAcompte(Acompte $acompte): ?OperationTresorerie
    {
        if ($this->dejaEnregistre($acompte) || ! $acompte->type->bougeDeLArgent() || ! $acompte->mode || abs((float) $acompte->montant) < 0.01) {
            return null;
        }
        $acompte->loadMissing('client', 'commande');
        $versement = (float) $acompte->montant > 0;

        return $this->creer([
            'compte_id' => CompteTresorerie::pourMode($acompte->mode)->id,
            'date_operation' => $acompte->created_at ?? now(),
            'montant' => (float) $acompte->montant,
            'categorie' => $versement ? CategorieOperation::Encaissement : CategorieOperation::Remboursement,
            'libelle' => trim(($versement ? 'Acompte ' : 'Remboursement d\'acompte ').$acompte->numero
                .($acompte->commande ? ' (commande '.$acompte->commande->numero.')' : '').' — '.$acompte->client?->nom),
            'reference' => $acompte->reference,
            'source_type' => Acompte::class,
            'source_id' => $acompte->id,
            'user_id' => $acompte->user_id,
        ]);
    }

    /** Manquant (−) ou excédent (+) constaté au comptage de la caisse. */
    public function depuisCloture(SessionCaisse $session): ?OperationTresorerie
    {
        if (! $session->fermee_le || abs((float) $session->ecart) < 0.01 || $this->dejaEnregistre($session)) {
            return null;
        }

        return $this->creer([
            'compte_id' => CompteTresorerie::caisse()->id,
            'date_operation' => $session->fermee_le,
            'montant' => (float) $session->ecart,
            'categorie' => CategorieOperation::EcartCaisse,
            'libelle' => ((float) $session->ecart < 0 ? 'Manquant' : 'Excédent').' à la clôture de caisse n° '.$session->id,
            'source_type' => SessionCaisse::class,
            'source_id' => $session->id,
            'user_id' => $session->user_id,
        ]);
    }

    /** Reprise des paiements, remboursements et écarts enregistrés avant la trésorerie (idempotent). */
    public function rattraperHistorique(): int
    {
        $n = 0;
        Paiement::query()->orderBy('id')->each(function (Paiement $p) use (&$n) {
            $n += $this->depuisPaiement($p) ? 1 : 0;
        });
        Retour::query()->orderBy('id')->each(function (Retour $r) use (&$n) {
            $n += $this->depuisRetour($r) ? 1 : 0;
        });
        SessionCaisse::query()->whereNotNull('fermee_le')->orderBy('id')->each(function (SessionCaisse $s) use (&$n) {
            $n += $this->depuisCloture($s) ? 1 : 0;
        });

        return $n;
    }

    // ================================================================ saisies du bureau

    public function depense(
        CompteTresorerie $compte,
        CategorieOperation $categorie,
        float $montant,
        string $libelle,
        User $user,
        $date = null,
        ?string $reference = null,
        UploadedFile|string|null $justificatif = null,
    ): OperationTresorerie {
        if (! $categorie->estDepense()) {
            throw new CaisseException('Choisissez une catégorie de dépense.');
        }

        return $this->creer([
            'compte_id' => $compte->id,
            'date_operation' => $this->date($date),
            'montant' => -$this->positif($montant),
            'categorie' => $categorie,
            'libelle' => $libelle,
            'reference' => $reference,
            'justificatif' => $this->stockerJustificatif($justificatif),
            'user_id' => $user->id,
        ]);
    }

    /** Petite dépense payée avec l'argent du tiroir, pendant la session : réduit les espèces attendues. */
    public function sortieDeCaisse(SessionCaisse $session, CategorieOperation $categorie, float $montant, string $libelle, User $user): OperationTresorerie
    {
        return DB::transaction(function () use ($session, $categorie, $montant, $libelle, $user) {
            $session = SessionCaisse::whereKey($session->id)->lockForUpdate()->firstOrFail();
            if (! $session->estOuverte()) {
                throw new CaisseException('La caisse est clôturée.');
            }
            if (! array_key_exists($categorie->value, CategorieOperation::sortiesDeCaisse())) {
                throw new CaisseException('Cette dépense se saisit au bureau.');
            }
            if (trim($libelle) === '') {
                throw new CaisseException('Indiquez le motif de la sortie (ex. « taxi livraison Mitsamiouli »).');
            }
            $montant = $this->positif($montant);
            if ($montant > $session->especesAttendues()) {
                throw new CaisseException('Pas assez d\'espèces dans le tiroir.');
            }

            return $this->creer([
                'compte_id' => CompteTresorerie::caisse()->id,
                'date_operation' => today(),
                'montant' => -$montant,
                'categorie' => $categorie,
                'libelle' => $libelle,
                'session_caisse_id' => $session->id,
                'user_id' => $user->id,
            ]);
        });
    }

    /** Ex. dépôt des espèces à la banque, retrait au guichet, recharge mobile money. */
    public function transferer(CompteTresorerie $de, CompteTresorerie $vers, float $montant, User $user, $date = null, ?string $libelle = null, ?string $reference = null): array
    {
        if ($de->is($vers)) {
            throw new CaisseException('Choisissez deux comptes différents.');
        }
        $montant = $this->positif($montant);
        $id = (string) Str::uuid();
        $date = $this->date($date);
        $libelle = $libelle ?: "Transfert {$de->nom} → {$vers->nom}";

        return DB::transaction(fn () => [
            $this->creer(['compte_id' => $de->id, 'date_operation' => $date, 'montant' => -$montant, 'categorie' => CategorieOperation::Transfert,
                'libelle' => $libelle, 'reference' => $reference, 'transfert_id' => $id, 'user_id' => $user->id]),
            $this->creer(['compte_id' => $vers->id, 'date_operation' => $date, 'montant' => $montant, 'categorie' => CategorieOperation::Transfert,
                'libelle' => $libelle, 'reference' => $reference, 'transfert_id' => $id, 'user_id' => $user->id]),
        ]);
    }

    /** Argent mis (apport) ou pris (retrait) par le patron. */
    public function apportRetrait(CompteTresorerie $compte, CategorieOperation $sens, float $montant, User $user, $date = null, ?string $libelle = null): OperationTresorerie
    {
        if (! in_array($sens, [CategorieOperation::Apport, CategorieOperation::Retrait], true)) {
            throw new CaisseException('Apport ou retrait uniquement.');
        }
        $montant = $this->positif($montant);

        return $this->creer([
            'compte_id' => $compte->id,
            'date_operation' => $this->date($date),
            'montant' => $sens === CategorieOperation::Apport ? $montant : -$montant,
            'categorie' => $sens,
            'libelle' => $libelle ?: $sens->getLabel(),
            'user_id' => $user->id,
        ]);
    }

    /** Règlement (total ou acompte) d'une commande fournisseur. */
    public function payerFournisseur(CommandeAchat $commande, CompteTresorerie $compte, float $montant, User $user, $date = null, ?string $reference = null): OperationTresorerie
    {
        return DB::transaction(function () use ($commande, $compte, $montant, $user, $date, $reference) {
            $commande = CommandeAchat::whereKey($commande->id)->lockForUpdate()->with(['lignes', 'fournisseur'])->firstOrFail();
            if (in_array($commande->statut, [StatutCommandeAchat::Brouillon, StatutCommandeAchat::Annulee], true)) {
                throw new CaisseException('Passez d\'abord la commande au fournisseur.');
            }
            $montant = $this->positif($montant);
            if ($montant > $commande->resteAPayer() + 0.5) {
                throw new CaisseException('Le montant dépasse le reste à payer ('.number_format($commande->resteAPayer(), 0, ',', ' ').' KMF).');
            }

            return $this->creer([
                'compte_id' => $compte->id,
                'date_operation' => $this->date($date),
                'montant' => -$montant,
                'categorie' => CategorieOperation::AchatFournisseur,
                'libelle' => 'Commande '.$commande->numero.' — '.$commande->fournisseur->nom,
                'reference' => $reference,
                'source_type' => CommandeAchat::class,
                'source_id' => $commande->id,
                'fournisseur_id' => $commande->fournisseur_id,
                'user_id' => $user->id,
            ]);
        });
    }

    /** Une saisie erronée ne s'efface pas : on passe l'opération inverse (traçabilité). */
    public function annuler(OperationTresorerie $operation, User $user, string $motif): array
    {
        if (! $operation->peutEtreAnnulee()) {
            throw new CaisseException('Cette opération ne peut pas être annulée ici (vente, retour ou clôture : passez par la caisse).');
        }

        return DB::transaction(function () use ($operation, $user, $motif) {
            $operations = $operation->transfert_id
                ? OperationTresorerie::where('transfert_id', $operation->transfert_id)->whereNull('annule_operation_id')->get()
                : collect([$operation]);

            return $operations->map(fn (OperationTresorerie $o) => $this->creer([
                'compte_id' => $o->compte_id,
                'date_operation' => today(),
                'montant' => -(float) $o->montant,
                'categorie' => $o->categorie,
                'libelle' => 'Annulation : '.$o->libelle.' ('.$motif.')',
                'source_type' => $o->source_type,
                'source_id' => $o->source_id,
                'fournisseur_id' => $o->fournisseur_id,
                'session_caisse_id' => $o->sessionCaisse?->estOuverte() ? $o->session_caisse_id : null,
                'annule_operation_id' => $o->id,
                'user_id' => $user->id,
            ]))->all();
        });
    }

    // ================================================================ interne

    private function creer(array $donnees): OperationTresorerie
    {
        $donnees['montant'] = round((float) $donnees['montant'], 2);

        return OperationTresorerie::create($donnees);
    }

    private function dejaEnregistre(object $source): bool
    {
        return OperationTresorerie::where('source_type', $source::class)->where('source_id', $source->id)
            ->whereNull('annule_operation_id')->exists();
    }

    private function positif(float $montant): float
    {
        $montant = round($montant, 2);
        if ($montant <= 0) {
            throw new CaisseException('Le montant doit être positif.');
        }

        return $montant;
    }

    private function date($date): Carbon
    {
        $date = $date ? Carbon::parse($date) : today();
        if ($date->isAfter(today())) {
            throw new CaisseException('La date ne peut pas être dans le futur.');
        }

        return $date;
    }

    private function stockerJustificatif(UploadedFile|string|null $fichier): ?string
    {
        return $fichier instanceof UploadedFile ? $fichier->store('justificatifs/'.now()->format('Y-m'), 'public') : $fichier;
    }
}
