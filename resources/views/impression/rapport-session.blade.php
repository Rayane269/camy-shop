@php
    $b = config('boutique');
    $kmf = fn ($v) => number_format((float) $v, 0, ',', ' ') . ' KMF';
    $modes = \App\Enums\ModePaiement::cases();
    $totalEncaisse = array_sum($encaissements);
    $totalRembourse = array_sum($remboursements);
    $acomptes ??= collect();
    $acomptesEspeces = $acomptes->filter(fn ($a) => $a->mode === \App\Enums\ModePaiement::Especes)->sum('montant');
    $especesAttendues = $session->estOuverte() ? $session->especesAttendues() : (float) $session->especes_attendues;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Rapport de caisse #{{ $session->id }}</title>
    <style>
        @page { size: A4; margin: 15mm; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 12px; color: #111; max-width: 190mm; margin: 0 auto; padding: 10px; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        h2 { font-size: 14px; margin: 18px 0 6px; border-bottom: 2px solid #111; padding-bottom: 3px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 4px 6px; border-bottom: 1px solid #ddd; text-align: left; }
        th { background: #f3f4f6; font-size: 11px; text-transform: uppercase; }
        .r { text-align: right; white-space: nowrap; }
        .b { font-weight: bold; }
        .entete { display: flex; justify-content: space-between; align-items: flex-start; }
        .ecart-neg { color: #b91c1c; font-weight: bold; }
        .ecart-pos { color: #15803d; font-weight: bold; }
        .imprimer { margin: 10px 0; }
        @media print { .imprimer { display: none; } }
    </style>
</head>
<body>
    @unless ($pourEmail ?? false)
        <div class="imprimer"><button onclick="window.print()">🖨 Imprimer</button></div>
    @endunless

    <div class="entete">
        <div>
            <h1>Rapport de caisse n° {{ $session->id }}</h1>
            <div>{{ $b['nom'] }} — {{ $session->depot->nom }}</div>
        </div>
        <div class="r">
            <div>Caissier : <span class="b">{{ $session->user->name }}</span></div>
            <div>Ouverture : {{ $session->ouverte_le->format('d/m/Y H:i') }}</div>
            <div>Clôture : {{ $session->fermee_le?->format('d/m/Y H:i') ?? 'EN COURS' }}</div>
        </div>
    </div>

    <h2>Résumé</h2>
    <table>
        <tr><td>Nombre de ventes</td><td class="r">{{ $ventes->count() }}</td></tr>
        <tr><td>Chiffre d'affaires (ventes de la session)</td><td class="r b">{{ $kmf($ventes->sum('total')) }}</td></tr>
        <tr><td>Retours de la session</td><td class="r">-{{ $kmf($retours->sum('total')) }}</td></tr>
        <tr><td>Ventes à crédit (reste dû)</td><td class="r">{{ $kmf($ventes->sum(fn ($v) => $v->resteDu())) }}</td></tr>
    </table>

    <h2>Encaissements par moyen de paiement</h2>
    <table>
        <thead><tr><th>Moyen</th><th class="r">Encaissé</th><th class="r">Remboursé</th><th class="r">Net</th></tr></thead>
        <tbody>
            @foreach ($modes as $m)
                @php $enc = $encaissements[$m->value] ?? 0; $rem = $remboursements[$m->value] ?? 0; @endphp
                @if ($enc || $rem)
                    <tr><td>{{ $m->label() }}</td><td class="r">{{ $kmf($enc) }}</td><td class="r">{{ $kmf($rem) }}</td><td class="r b">{{ $kmf($enc - $rem) }}</td></tr>
                @endif
            @endforeach
            <tr class="b"><td>Total</td><td class="r">{{ $kmf($totalEncaisse) }}</td><td class="r">{{ $kmf($totalRembourse) }}</td><td class="r">{{ $kmf($totalEncaisse - $totalRembourse) }}</td></tr>
        </tbody>
    </table>
    <p style="font-size:11px;color:#555">Les encaissements incluent les règlements de crédits d'anciennes ventes reçus pendant cette session.
        La ligne « Acompte / avoir » est payée avec de l'argent déjà reçu : elle n'entre pas dans le tiroir.</p>

    @if ($acomptes->isNotEmpty())
        <h2>Acomptes (réservations, colis)</h2>
        <table>
            <thead><tr><th>N°</th><th>Client</th><th>Commande</th><th>Moyen</th><th class="r">Montant</th></tr></thead>
            <tbody>
                @foreach ($acomptes as $a)
                    <tr><td>{{ $a->numero }}</td><td>{{ $a->client?->nom }}</td><td>{{ $a->commande?->numero ?? '—' }}</td><td>{{ $a->mode?->label() }}</td><td class="r">{{ $kmf($a->montant) }}</td></tr>
                @endforeach
                <tr class="b"><td colspan="4">Total net</td><td class="r">{{ $kmf($acomptes->sum('montant')) }}</td></tr>
            </tbody>
        </table>
    @endif

    <h2>Contrôle des espèces</h2>
    <table>
        <tr><td>Fond de caisse initial</td><td class="r">{{ $kmf($session->fond_initial) }}</td></tr>
        <tr><td>+ Espèces encaissées</td><td class="r">{{ $kmf($encaissements['especes'] ?? 0) }}</td></tr>
        <tr><td>− Espèces remboursées</td><td class="r">{{ $kmf($remboursements['especes'] ?? 0) }}</td></tr>
        @if ($acomptesEspeces)
            <tr><td>{{ $acomptesEspeces >= 0 ? '+' : '−' }} Acomptes en espèces (net)</td><td class="r">{{ $kmf(abs($acomptesEspeces)) }}</td></tr>
        @endif
        @foreach ($sorties ?? [] as $s)
            <tr><td>− Sortie : {{ $s->libelle }}</td><td class="r">{{ $kmf(-$s->montant) }}</td></tr>
        @endforeach
        <tr class="b"><td>= Espèces attendues</td><td class="r">{{ $kmf($especesAttendues) }}</td></tr>
        @unless ($session->estOuverte())
            <tr class="b"><td>Espèces comptées</td><td class="r">{{ $kmf($session->especes_comptees) }}</td></tr>
            <tr>
                <td class="b">Écart</td>
                <td class="r {{ (float) $session->ecart < 0 ? 'ecart-neg' : ((float) $session->ecart > 0 ? 'ecart-pos' : 'b') }}">
                    {{ (float) $session->ecart > 0 ? '+' : '' }}{{ $kmf($session->ecart) }}
                </td>
            </tr>
        @endunless
    </table>
    @if ($session->notes) <p><span class="b">Remarques :</span> {{ $session->notes }}</p> @endif

    <h2>Détail des ventes</h2>
    <table>
        <thead><tr><th>N°</th><th>Heure</th><th>Client</th><th class="r">Total</th><th class="r">Payé</th><th class="r">Reste dû</th></tr></thead>
        <tbody>
            @forelse ($ventes as $v)
                <tr>
                    <td>{{ $v->numero }}</td>
                    <td>{{ $v->created_at->format('H:i') }}</td>
                    <td>{{ $v->client->nom }}</td>
                    <td class="r">{{ $kmf($v->total) }}</td>
                    <td class="r">{{ $kmf($v->montant_paye) }}</td>
                    <td class="r">{{ $v->resteDu() > 0 ? $kmf($v->resteDu()) : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6">Aucune vente.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($retours->isNotEmpty())
        <h2>Retours</h2>
        <table>
            <thead><tr><th>N°</th><th>Vente</th><th>Motif</th><th class="r">Valeur</th><th class="r">Remboursé</th></tr></thead>
            <tbody>
                @foreach ($retours as $r)
                    <tr><td>{{ $r->numero }}</td><td>{{ $r->vente->numero }}</td><td>{{ $r->motif }}</td><td class="r">{{ $kmf($r->total) }}</td><td class="r">{{ $kmf($r->montant_rembourse) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p style="margin-top:30px">Signature caissier : ____________________ &nbsp;&nbsp;&nbsp; Signature responsable : ____________________</p>
    <p style="font-size:10px;color:#777">Imprimé le {{ now()->format('d/m/Y H:i') }}</p>
</body>
</html>
