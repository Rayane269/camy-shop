<?php

namespace App\Services;

use App\Enums\CategorieOperation;
use App\Enums\StatutPresence;
use App\Models\Avance;
use App\Models\CompteTresorerie;
use App\Models\Employe;
use App\Models\Paie;
use App\Models\Pointage;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Présences, avances et salaires. L'argent passe par la trésorerie (catégorie « Salaires et primes »). */
class PersonnelService
{
    public function __construct(private TresorerieService $tresorerie) {}

    // ================================================================ présences

    /** Pointage automatique à la première connexion du jour (rien si déjà pointé). */
    public function pointerArrivee(User $user, ?Carbon $maintenant = null): ?Pointage
    {
        $employe = Employe::where('user_id', $user->id)->where('actif', true)->first();
        if (! $employe) {
            return null;
        }
        $maintenant ??= now();

        $debut = Carbon::parse($maintenant->toDateString().' '.config('boutique.personnel.heure_debut', '08:00'))
            ->addMinutes(config('boutique.personnel.tolerance_minutes', 15));

        return Pointage::firstOrCreate(
            ['employe_id' => $employe->id, 'date' => $maintenant->toDateString()],
            ['statut' => $maintenant->greaterThan($debut) ? StatutPresence::Retard : StatutPresence::Present, 'arrivee' => $maintenant->format('H:i')],
        );
    }

    /** Saisie ou correction par le patron. */
    public function pointer(Employe $employe, $date, StatutPresence $statut, User $par, ?string $note = null, ?string $arrivee = null, ?string $depart = null): Pointage
    {
        $date = Carbon::parse($date)->toDateString();
        $this->verifierMoisOuvert($employe, $date);

        $pointage = Pointage::firstOrNew(['employe_id' => $employe->id, 'date' => $date]);
        $pointage->fill([
            'statut' => $statut,
            'note' => $note,
            'arrivee' => $arrivee ?? $pointage->arrivee,
            'depart' => $depart ?? $pointage->depart,
            'saisi_par' => $par->id,
        ])->save();

        return $pointage;
    }

    /** Tous les employés actifs non pointés ce jour-là sont marqués présents. */
    public function tousPresents($date, User $par): int
    {
        $date = Carbon::parse($date)->toDateString();
        $n = 0;
        foreach (Employe::actifs()->get() as $employe) {
            if (! Pointage::where('employe_id', $employe->id)->whereDate('date', $date)->exists()) {
                $this->pointer($employe, $date, StatutPresence::Present, $par);
                $n++;
            }
        }

        return $n;
    }

    // ================================================================ avances

    public function avance(Employe $employe, float $montant, CompteTresorerie $compte, User $par, $date = null, ?string $motif = null): Avance
    {
        if ($montant <= 0) {
            throw new CaisseException('Le montant doit être positif.');
        }
        $date = Carbon::parse($date ?? today());

        return DB::transaction(function () use ($employe, $montant, $compte, $par, $date, $motif) {
            $operation = $this->tresorerie->depense($compte, CategorieOperation::Salaires, $montant,
                'Avance sur salaire — '.$employe->nom.($motif ? " ({$motif})" : ''), $par, $date);

            return Avance::create([
                'employe_id' => $employe->id,
                'date' => $date,
                'montant' => $montant,
                'motif' => $motif,
                'compte_id' => $compte->id,
                'operation_id' => $operation->id,
                'user_id' => $par->id,
            ]);
        });
    }

    // ================================================================ paie

    /** Prépare (ou recalcule) les salaires du mois pour tous les employés actifs. Les salaires payés ne bougent pas. */
    public function preparerMois(string $mois, User $par): Collection
    {
        $debut = $this->debut($mois);

        return Employe::actifs()
            ->where(fn ($query) => $query->whereNull('date_embauche')->orWhereDate('date_embauche', '<=', $debut->copy()->endOfMonth()))
            ->get()
            ->map(fn (Employe $e) => $this->calculer($e, $mois, $par));
    }

    public function calculer(Employe $employe, string $mois, User $par, ?float $primes = null, ?string $motifPrimes = null): Paie
    {
        $debut = $this->debut($mois);
        $paie = Paie::firstOrNew(['employe_id' => $employe->id, 'mois' => $mois]);
        if ($paie->estPayee()) {
            return $paie;
        }

        $jours = Pointage::where('employe_id', $employe->id)
            ->whereBetween('date', [$debut->toDateString(), $debut->copy()->endOfMonth()->toDateString()])
            ->get()
            ->sum(fn (Pointage $p) => $p->statut->joursRetenus());

        $base = (float) $employe->salaire_base;
        $retenue = round($base / max(1, (int) config('boutique.personnel.jours_par_mois', 26)) * $jours);
        $avances = (float) $employe->avances()->whereNull('paie_id')
            ->whereDate('date', '<=', $debut->copy()->endOfMonth())->sum('montant');
        $primes ??= (float) $paie->primes;

        $paie->fill([
            'salaire_base' => $base,
            'jours_absence' => $jours,
            'retenue_absences' => $retenue,
            'primes' => $primes,
            'motif_primes' => $motifPrimes ?? $paie->motif_primes,
            'avances' => $avances,
            'net' => round($base - $retenue + $primes - $avances, 2),
            'statut' => 'brouillon',
            'user_id' => $par->id,
        ])->save();

        return $paie;
    }

    /** Verse le salaire : sortie de trésorerie, avances du mois soldées, fiche figée. */
    public function payer(Paie $paie, CompteTresorerie $compte, User $par, $date = null): Paie
    {
        return DB::transaction(function () use ($paie, $compte, $par, $date) {
            $paie = Paie::whereKey($paie->id)->lockForUpdate()->with('employe')->firstOrFail();
            if ($paie->estPayee()) {
                throw new CaisseException('Ce salaire est déjà payé.');
            }
            $paie = $this->calculer($paie->employe, $paie->mois, $par, (float) $paie->primes, $paie->motif_primes);
            if ((float) $paie->net < 0) {
                throw new CaisseException('Les avances dépassent le salaire du mois : réduisez-les ou ajoutez une prime.');
            }
            $date = Carbon::parse($date ?? today());

            $operation = (float) $paie->net > 0
                ? $this->tresorerie->depense($compte, CategorieOperation::Salaires, (float) $paie->net,
                    'Salaire '.$paie->libelleMois().' — '.$paie->employe->nom, $par, $date)
                : null;

            $paie->employe->avances()->whereNull('paie_id')->whereDate('date', '<=', $paie->debutMois()->endOfMonth())
                ->update(['paie_id' => $paie->id]);

            $paie->update([
                'statut' => 'payee',
                'payee_le' => $date,
                'compte_id' => $compte->id,
                'operation_id' => $operation?->id,
                'user_id' => $par->id,
            ]);

            return $paie;
        });
    }

    // ================================================================ interne

    private function debut(string $mois): Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $mois)) {
            throw new CaisseException('Mois invalide.');
        }

        return Carbon::createFromFormat('Y-m-d', $mois.'-01')->startOfDay();
    }

    private function verifierMoisOuvert(Employe $employe, string $date): void
    {
        if (Paie::where('employe_id', $employe->id)->where('mois', substr($date, 0, 7))->where('statut', 'payee')->exists()) {
            throw new CaisseException('Le salaire de ce mois est déjà payé : les présences ne peuvent plus changer.');
        }
    }
}
