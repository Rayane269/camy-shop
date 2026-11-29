@php
    $b = config('boutique');
    $kmf = fn ($v) => number_format((float) $v, 0, ',', ' ');
    $qte = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', ' '), '0'), ',');
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Ticket {{ $vente->numero }}</title>
    <style>
        /* Ticket pour imprimante thermique 80 mm (zone imprimable ~72 mm) */
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body { width: 72mm; margin: 0 auto; padding: 3mm 0 6mm; font-family: 'DejaVu Sans Mono', 'Courier New', monospace; font-size: 11px; color: #000; line-height: 1.35; }
        .c { text-align: center; }
        .r { text-align: right; }
        .b { font-weight: bold; }
        .grand { font-size: 15px; font-weight: bold; }
        .sep { border-top: 1px dashed #000; margin: 2mm 0; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 0.4mm 0; }
        .code-barre svg { max-width: 100%; height: 38px; }
        .nom { font-size: 16px; font-weight: bold; letter-spacing: .5px; }
        @media screen { body { margin-top: 10px; box-shadow: 0 0 6px #aaa; padding: 4mm; width: 80mm; } }
    </style>
</head>
<body>
    <div class="c">
        <div class="nom">{{ $b['nom'] }}</div>
        <div>{{ $b['activite'] }}</div>
        <div>{{ $b['adresse'] }}</div>
        <div>Tél : {{ $b['telephone'] }}</div>
        @if ($b['nif']) <div>NIF : {{ $b['nif'] }}</div> @endif
    </div>

    <div class="sep"></div>
    <div>Ticket : <span class="b">{{ $vente->numero }}</span></div>
    <div>Date : {{ $vente->created_at->format('d/m/Y H:i') }}</div>
    <div>Caissier : {{ $vente->user->name }}</div>
    @unless ($vente->client->estComptoir())
        <div>Client : {{ $vente->client->nom }}</div>
        @if ($vente->client->telephone) <div>Tél. client : {{ $vente->client->telephone }}</div> @endif
    @endunless
    <div class="sep"></div>

    <table>
        @foreach ($vente->lignes as $l)
            <tr><td colspan="2">{{ $l->designation }}</td></tr>
            <tr>
                <td>&nbsp;&nbsp;{{ $qte($l->quantite) }} x {{ $kmf($l->prix_unitaire) }}</td>
                <td class="r">{{ $kmf($l->total) }}</td>
            </tr>
        @endforeach
    </table>

    <div class="sep"></div>
    <div style="text-align:center; font-size:20px; font-weight:900">{{ $qte($vente->nombreArticles()) }} ARTICLE(S)</div>

    <div class="sep"></div>
    <table>
        @if ((float) $vente->remise > 0)
            <tr><td>Sous-total</td><td class="r">{{ $kmf($vente->sous_total) }}</td></tr>
            <tr><td>Remise{{ $vente->remise_pourcentage ? " ".$qte($vente->remise_pourcentage)." %" : "" }}</td><td class="r">-{{ $kmf($vente->remise) }}</td></tr>
        @endif
        <tr class="grand"><td>NET À PAYER</td><td class="r">{{ $kmf($vente->total) }} KMF</td></tr>
    </table>

    <div class="sep"></div>
    <table>
        @php $renduAffiche = false; @endphp
        @foreach ($vente->paiements as $p)
            @php
                // Pour les espèces on affiche le montant reçu du client (montant retenu + monnaie rendue)
                $montant = (float) $p->montant;
                if ($p->mode === \App\Enums\ModePaiement::Especes && ! $renduAffiche) {
                    $montant += (float) $vente->monnaie_rendue;
                    $renduAffiche = true;
                }
            @endphp
            <tr>
                <td>{{ $p->mode->label() }}@if ($p->reference) <br>&nbsp;&nbsp;Réf. {{ $p->reference }}@endif</td>
                <td class="r">{{ $kmf($montant) }}</td>
            </tr>
        @endforeach
        @if ((float) $vente->monnaie_rendue > 0)
            <tr><td>Monnaie rendue</td><td class="r">{{ $kmf($vente->monnaie_rendue) }}</td></tr>
        @endif
        @if ($vente->resteDu() > 0)
            <tr class="b"><td>RESTE DÛ</td><td class="r">{{ $kmf($vente->resteDu()) }} KMF</td></tr>
        @endif
    </table>

    @if ($vente->retours->isNotEmpty())
        <div class="sep"></div>
        <div class="b">Retours</div>
        @foreach ($vente->retours as $r)
            <div>{{ $r->numero }} du {{ $r->created_at->format('d/m/Y') }} : -{{ $kmf($r->total) }}</div>
        @endforeach
    @endif

    <div class="sep"></div>
    {{-- Code-barre du numéro : scanné par « Scanner retour » dans l'espace caisse --}}
    <div class="c code-barre">
        {!! (new \Picqer\Barcode\BarcodeGeneratorSVG())->getBarcode($vente->numero, \Picqer\Barcode\BarcodeGeneratorSVG::TYPE_CODE_128, 1.4, 38) !!}
        <div>{{ $vente->numero }}</div>
    </div>
    <div class="sep"></div>
    <div class="c">{{ $b['pied_ticket'] }}</div>
    @if ($b['site']) <div class="c">{{ $b['site'] }}</div> @endif
</body>
</html>
