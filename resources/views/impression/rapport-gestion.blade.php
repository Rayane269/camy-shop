@extends('impression.document')

@section('contenu')
    @php $n = fn ($v) => number_format((float) $v, 0, ',', ' '); $r = $rapport; @endphp

    <table class="lignes">
        <thead><tr><th>Chiffres de la période</th><th class="r">KMF</th></tr></thead>
        <tbody>
            <tr><td>Chiffre d'affaires ({{ $r['nb_ventes'] }} ventes, panier moyen {{ $n($r['panier_moyen']) }})</td><td class="r b">{{ $n($r['chiffre_affaires']) }}</td></tr>
            <tr><td>− Coût d'achat des articles vendus</td><td class="r">{{ $n($r['cout_marchandises']) }}</td></tr>
            <tr><td class="b">= Marge brute {{ $r['taux_marge'] !== null ? '('.number_format($r['taux_marge'], 1, ',', ' ').' %)' : '' }}</td><td class="r b">{{ $n($r['marge']) }}</td></tr>
            <tr><td>− Dépenses</td><td class="r">{{ $n($r['total_depenses']) }}</td></tr>
            <tr><td class="b bleu">= Résultat</td><td class="r b bleu">{{ $n($r['resultat']) }}</td></tr>
        </tbody>
    </table>

    <table style="margin-top: 6px"><tr>
        <td style="width: 50%; padding-right: 6px">
            <table class="lignes">
                <thead><tr><th>Dépenses par nature</th><th class="r">KMF</th></tr></thead>
                <tbody>
                    @forelse ($r['depenses'] as $d) <tr><td>{{ $d->libelle }}</td><td class="r">{{ $n($d->total) }}</td></tr>
                    @empty <tr><td colspan="2" class="muted">Aucune</td></tr> @endforelse
                </tbody>
            </table>
            <table class="lignes">
                <thead><tr><th>Argent reçu des clients</th><th class="r">KMF</th></tr></thead>
                <tbody>
                    @forelse ($r['encaissements'] as $e) <tr><td>{{ $e->nom }}</td><td class="r">{{ $n($e->total) }}</td></tr>
                    @empty <tr><td colspan="2" class="muted">—</td></tr> @endforelse
                </tbody>
            </table>
        </td>
        <td style="width: 50%; padding-left: 6px">
            <table class="lignes">
                <thead><tr><th>Ventes par catégorie</th><th class="r">CA</th><th class="r">Marge</th></tr></thead>
                <tbody>
                    @forelse ($r['par_categorie'] as $c) <tr><td>{{ $c->nom }}</td><td class="r">{{ $n($c->ca) }}</td><td class="r">{{ $n($c->marge) }}</td></tr>
                    @empty <tr><td colspan="3" class="muted">—</td></tr> @endforelse
                </tbody>
            </table>
            <table class="lignes">
                <thead><tr><th>Situation au {{ now()->format('d/m/Y') }}</th><th class="r">KMF</th></tr></thead>
                <tbody>
                    <tr><td>Trésorerie disponible</td><td class="r">{{ $n($r['tresorerie']) }}</td></tr>
                    <tr><td>Stock (coût d'achat)</td><td class="r">{{ $n($r['stock_valeur']) }}</td></tr>
                    <tr><td>Créances clients</td><td class="r">{{ $n($r['creances']) }}</td></tr>
                    <tr><td>Dettes fournisseurs</td><td class="r">{{ $n($r['dettes_fournisseurs']) }}</td></tr>
                </tbody>
            </table>
        </td>
    </tr></table>

    <table class="lignes">
        <thead><tr><th>Meilleures ventes</th><th class="r">Qté</th><th class="r">CA</th><th class="r">Marge</th></tr></thead>
        <tbody>
            @forelse ($r['top_produits'] as $p)
                <tr><td>{{ $p->nom }}</td><td class="r">{{ rtrim(rtrim(number_format($p->quantite, 3, ',', ' '), '0'), ',') }}</td><td class="r">{{ $n($p->ca) }}</td><td class="r">{{ $n($p->marge) }}</td></tr>
            @empty <tr><td colspan="4" class="muted">Aucune vente</td></tr> @endforelse
        </tbody>
    </table>
@endsection
