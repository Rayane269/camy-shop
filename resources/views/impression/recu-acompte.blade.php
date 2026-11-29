@php
    $b = config('boutique');
    $kmf = fn ($v) => number_format((float) $v, 0, ',', ' ');
    $qte = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', ' '), '0'), ',');
    $c = $acompte->commande;
    $versement = (float) $acompte->montant >= 0;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Reçu {{ $acompte->numero }}</title>
    <style>
        @page { size: 80mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body { width: 72mm; margin: 0 auto; padding: 3mm 0 6mm; font-family: 'DejaVu Sans Mono', 'Courier New', monospace; font-size: 11px; color: #000; line-height: 1.35; }
        .c { text-align: center; } .r { text-align: right; } .b { font-weight: bold; }
        .grand { font-size: 15px; font-weight: bold; }
        .sep { border-top: 1px dashed #000; margin: 2mm 0; }
        table { width: 100%; border-collapse: collapse; } td { vertical-align: top; padding: 0.4mm 0; }
        .code-barre svg { max-width: 100%; height: 38px; }
        .nom { font-size: 16px; font-weight: bold; letter-spacing: .5px; }
        @media screen { body { margin-top: 10px; box-shadow: 0 0 6px #aaa; padding: 4mm; width: 80mm; } }
    </style>
</head>
<body>
    <div class="c">
        <div class="nom">{{ $b['nom'] }}</div>
        <div>{{ $b['adresse'] }}</div>
        <div>Tél : {{ $b['telephone'] }}</div>
    </div>
    <div class="sep"></div>
    <div class="c grand">{{ $versement ? 'REÇU D\'ACOMPTE' : 'REMBOURSEMENT D\'ACOMPTE' }}</div>
    <div class="c">{{ $acompte->numero }} — {{ $acompte->created_at->format('d/m/Y H:i') }}</div>
    <div class="sep"></div>
    <div>Client : {{ $acompte->client->nom }}</div>
    @if ($acompte->client->telephone) <div>Tél. : {{ $acompte->client->telephone }}</div> @endif
    <div>Caisse : {{ $acompte->user->name }}</div>

    @if ($c)
        <div class="sep"></div>
        <div class="b">Commande {{ $c->numero }}</div>
        <table>
            @foreach ($c->lignes as $l)
                <tr><td colspan="2">{{ $l->designation }}</td></tr>
                <tr><td>&nbsp;&nbsp;{{ $qte($l->quantite) }} x {{ $kmf($l->prix_unitaire) }}</td><td class="r">{{ $kmf($l->total) }}</td></tr>
            @endforeach
            <tr class="b"><td>Total commande</td><td class="r">{{ $kmf($c->total) }} KMF</td></tr>
        </table>
    @endif

    <div class="sep"></div>
    <table>
        <tr class="grand"><td>{{ $versement ? 'VERSÉ' : 'RENDU' }}</td><td class="r">{{ $kmf(abs((float) $acompte->montant)) }} KMF</td></tr>
        <tr><td>Mode</td><td class="r">{{ $acompte->mode?->label() ?? '—' }}</td></tr>
        @if ($acompte->reference) <tr><td colspan="2">&nbsp;&nbsp;Réf. {{ $acompte->reference }}</td></tr> @endif
        @if ($c)
            <tr><td>Total versé</td><td class="r">{{ $kmf($c->acompteVerse()) }}</td></tr>
            <tr class="b"><td>RESTE À LA LIVRAISON</td><td class="r">{{ $kmf($c->resteAPayer()) }} KMF</td></tr>
        @endif
        <tr><td>Solde acompte client</td><td class="r">{{ $kmf($acompte->client->soldeAcompte()) }}</td></tr>
    </table>

    @if ($c)
        <div class="sep"></div>
        <div class="c code-barre">
            {!! (new \Picqer\Barcode\BarcodeGeneratorSVG())->getBarcode($c->numero, \Picqer\Barcode\BarcodeGeneratorSVG::TYPE_CODE_128, 1.4, 38) !!}
            <div>{{ $c->numero }}</div>
        </div>
    @endif
    <div class="sep"></div>
    <div class="c">Présentez ce reçu pour retirer votre commande.</div>
</body>
</html>
