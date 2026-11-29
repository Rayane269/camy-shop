<?php

namespace App\Services;

use App\Enums\CategorieOperation;
use App\Enums\StatutCommandeAchat;
use App\Models\CommandeAchat;
use App\Models\CompteTresorerie;
use App\Models\OperationTresorerie;
use App\Models\Vente;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Chiffres de gestion d'une période : ventes, marges, dépenses, résultat.
 * Une vente compte à sa date ; un retour ultérieur la diminue (comme sur la facture).
 */
class RapportService
{
    /** Périodes proposées : clé => [libellé, du, au]. */
    public static function periodes(): array
    {
        $t = today();

        return [
            'jour' => ['Aujourd\'hui', $t->copy(), $t->copy()],
            'hier' => ['Hier', $t->copy()->subDay(), $t->copy()->subDay()],
            'semaine' => ['Cette semaine', $t->copy()->startOfWeek(), $t->copy()],
            'mois' => ['Ce mois', $t->copy()->startOfMonth(), $t->copy()],
            'mois_dernier' => ['Mois dernier', $t->copy()->subMonthNoOverflow()->startOfMonth(), $t->copy()->subMonthNoOverflow()->endOfMonth()],
            'annee' => ['Cette année', $t->copy()->startOfYear(), $t->copy()],
        ];
    }

    public function calculer($du, $au): array
    {
        $du = Carbon::parse($du)->startOfDay();
        $au = Carbon::parse($au)->endOfDay();

        $ventes = $this->ventes($du, $au);
        $ca = $ventes->sum(fn ($v) => (float) $v->total - (float) $v->total_retourne);
        $cout = (float) $this->lignes($du, $au)->sum(DB::raw('(vente_lignes.quantite - vente_lignes.quantite_retournee) * vente_lignes.cout_unitaire'));
        $marge = $ca - $cout;

        $depenses = $this->depenses($du, $au);
        $totalDepenses = $depenses->sum('total');

        return [
            'du' => $du,
            'au' => $au,
            'nb_ventes' => $ventes->count(),
            'chiffre_affaires' => round($ca, 2),
            'cout_marchandises' => round($cout, 2),
            'marge' => round($marge, 2),
            'taux_marge' => $ca > 0 ? round($marge / $ca * 100, 1) : null,
            'panier_moyen' => $ventes->count() ? round($ca / $ventes->count()) : 0,
            'remises' => round((float) $ventes->sum('remise'), 2),
            'depenses' => $depenses,
            'total_depenses' => round($totalDepenses, 2),
            'resultat' => round($marge - $totalDepenses, 2),
            'par_jour' => $this->parJour($ventes, $du, $au),
            'top_produits' => $this->topProduits($du, $au),
            'par_categorie' => $this->parCategorie($du, $au),
            'par_vendeur' => $this->parVendeur($ventes),
            'encaissements' => $this->encaissements($du, $au),
            'achats_fournisseurs' => round(-(float) OperationTresorerie::entre($du, $au)->where('categorie', CategorieOperation::AchatFournisseur)->sum('montant'), 2),
            // Situation à ce jour
            'creances' => round(Vente::aCredit()->get()->sum(fn (Vente $v) => $v->resteDu()), 2),
            'dettes_fournisseurs' => round($this->dettesFournisseurs(), 2),
            'tresorerie' => round(CompteTresorerie::actifs()->get()->sum(fn (CompteTresorerie $c) => $c->solde()), 2),
            'stock_valeur' => round($this->valeurStock(), 2),
        ];
    }

    private function ventes(Carbon $du, Carbon $au): Collection
    {
        return Vente::query()->whereBetween('created_at', [$du, $au])
            ->get(['id', 'user_id', 'total', 'total_retourne', 'remise', 'created_at']);
    }

    private function lignes(Carbon $du, Carbon $au)
    {
        return DB::table('vente_lignes')
            ->join('ventes', 'ventes.id', '=', 'vente_lignes.vente_id')
            ->whereBetween('ventes.created_at', [$du, $au]);
    }

    /** Montant net d'une ligne (retours déduits, avant remise globale). */
    private const NET = 'CASE WHEN vente_lignes.quantite = 0 THEN 0 ELSE vente_lignes.total * (vente_lignes.quantite - vente_lignes.quantite_retournee) / vente_lignes.quantite END';

    private const COUT = '(vente_lignes.quantite - vente_lignes.quantite_retournee) * vente_lignes.cout_unitaire';

    private function topProduits(Carbon $du, Carbon $au, int $limite = 15): Collection
    {
        return $this->lignes($du, $au)
            ->leftJoin('produits', 'produits.id', '=', 'vente_lignes.produit_id')
            ->groupBy('vente_lignes.produit_id', 'produits.nom', 'produits.unite')
            ->selectRaw('vente_lignes.produit_id, COALESCE(produits.nom, \'Prestations / lignes libres\') as nom, produits.unite as unite,
                SUM(vente_lignes.quantite - vente_lignes.quantite_retournee) as quantite,
                SUM('.self::NET.') as ca, SUM('.self::NET.' - '.self::COUT.') as marge')
            ->orderByDesc('ca')
            ->limit($limite)
            ->get()
            ->map(fn ($l) => (object) ['nom' => $l->nom, 'unite' => $l->unite, 'quantite' => (float) $l->quantite, 'ca' => (float) $l->ca, 'marge' => (float) $l->marge])
            ->filter(fn ($l) => abs($l->ca) > 0.009 || $l->quantite > 0)
            ->values();
    }

    private function parCategorie(Carbon $du, Carbon $au): Collection
    {
        return $this->lignes($du, $au)
            ->leftJoin('produits', 'produits.id', '=', 'vente_lignes.produit_id')
            ->leftJoin('categories', 'categories.id', '=', 'produits.categorie_id')
            ->groupBy('categories.nom')
            ->selectRaw('COALESCE(categories.nom, \'Prestations / lignes libres\') as nom, SUM('.self::NET.') as ca, SUM('.self::NET.' - '.self::COUT.') as marge')
            ->orderByDesc('ca')
            ->get()
            ->map(fn ($l) => (object) ['nom' => $l->nom, 'ca' => (float) $l->ca, 'marge' => (float) $l->marge])
            ->filter(fn ($l) => abs($l->ca) > 0.009)
            ->values();
    }

    private function parVendeur(Collection $ventes): Collection
    {
        $noms = DB::table('users')->whereIn('id', $ventes->pluck('user_id')->unique())->pluck('name', 'id');

        return $ventes->groupBy('user_id')
            ->map(fn (Collection $v, $id) => (object) [
                'nom' => $noms[$id] ?? '?',
                'nb' => $v->count(),
                'ca' => $v->sum(fn ($x) => (float) $x->total - (float) $x->total_retourne),
            ])
            ->sortByDesc('ca')->values();
    }

    /** Argent réellement reçu (paiements − remboursements) par mode. */
    private function encaissements(Carbon $du, Carbon $au): Collection
    {
        return OperationTresorerie::entre($du, $au)
            ->whereIn('categorie', [CategorieOperation::Encaissement, CategorieOperation::Remboursement])
            ->join('comptes_tresorerie', 'comptes_tresorerie.id', '=', 'operations_tresorerie.compte_id')
            ->groupBy('comptes_tresorerie.nom', 'comptes_tresorerie.ordre')
            ->orderBy('comptes_tresorerie.ordre')
            ->selectRaw('comptes_tresorerie.nom as nom, SUM(operations_tresorerie.montant) as total')
            ->get()
            ->map(fn ($l) => (object) ['nom' => $l->nom, 'total' => (float) $l->total]);
    }

    private function depenses(Carbon $du, Carbon $au): Collection
    {
        return OperationTresorerie::entre($du, $au)->depenses()
            ->groupBy('categorie')
            ->selectRaw('categorie, -SUM(montant) as total')
            ->get()
            ->map(fn ($l) => (object) ['categorie' => $l->categorie, 'libelle' => $l->categorie->getLabel(), 'total' => (float) $l->total])
            ->filter(fn ($l) => abs($l->total) > 0.009)
            ->sortByDesc('total')->values();
    }

    /** Chiffre d'affaires jour par jour (ou mois par mois au-delà de 62 jours). */
    private function parJour(Collection $ventes, Carbon $du, Carbon $au): Collection
    {
        $parMois = $du->diffInDays($au) > 62;
        $format = $parMois ? 'Y-m' : 'Y-m-d';
        $totaux = $ventes->groupBy(fn ($v) => $v->created_at->format($format))
            ->map(fn (Collection $v) => $v->sum(fn ($x) => (float) $x->total - (float) $x->total_retourne));

        $periode = CarbonPeriod::create($du->copy()->startOfDay(), $parMois ? '1 month' : '1 day', $au->copy()->startOfDay());
        if ($parMois) {
            $periode = CarbonPeriod::create($du->copy()->startOfMonth(), '1 month', $au->copy()->startOfMonth());
        }

        return collect($periode)->map(fn (Carbon $d) => (object) [
            'libelle' => $parMois ? $d->translatedFormat('M Y') : $d->format('d/m'),
            'total' => (float) ($totaux[$d->format($format)] ?? 0),
        ]);
    }

    private function dettesFournisseurs(): float
    {
        return CommandeAchat::query()
            ->whereNotIn('statut', [StatutCommandeAchat::Brouillon, StatutCommandeAchat::Annulee])
            ->with('lignes')->get()
            ->sum(fn (CommandeAchat $c) => $c->resteAPayer());
    }

    private function valeurStock(): float
    {
        return (float) DB::table('stocks')
            ->join('produits', 'produits.id', '=', 'stocks.produit_id')
            ->whereNull('produits.deleted_at')
            ->where('stocks.quantite', '>', 0)
            ->sum(DB::raw('stocks.quantite * produits.prix_achat'));
    }
}
