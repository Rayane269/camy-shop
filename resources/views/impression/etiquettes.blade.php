@php
    $gen = new \Picqer\Barcode\BarcodeGeneratorSVG();
    $boutique = config('boutique.nom');
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Étiquettes</title>
    <style>
        @page { size: A4; margin: 10mm 0 0 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, Helvetica, sans-serif; color: #000; }
        .barre { padding: 10px 16px; background: #051e3e; color: #fff; display: flex; gap: 12px; align-items: center; font-size: 14px; }
        .barre button { background: #ca9853; color: #051e3e; border: 0; padding: 8px 16px; font-weight: bold; border-radius: 6px; cursor: pointer; }
        .planche { display: grid; grid-template-columns: repeat(3, 70mm); grid-auto-rows: 37mm; width: 210mm; }
        .case { padding: 2.5mm 3mm; overflow: hidden; display: flex; flex-direction: column; justify-content: space-between; text-align: center; }
        .boutique { font-size: 6.5pt; letter-spacing: .12em; text-transform: uppercase; color: #333; }
        .nom { font-size: 8.5pt; font-weight: bold; line-height: 1.15; max-height: 2.3em; overflow: hidden; }
        .sous { font-size: 6.5pt; color: #333; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .bas { display: flex; align-items: flex-end; justify-content: space-between; gap: 2mm; }
        .code svg { height: 9mm; width: 38mm; display: block; }
        .code span { font-size: 6.5pt; font-family: monospace; }
        .prix { font-size: 13pt; font-weight: 900; white-space: nowrap; }
        .prix small { font-size: 7pt; font-weight: bold; }
        @media print { .barre { display: none; } .planche { break-inside: auto; } .case { break-inside: avoid; } }
    </style>
</head>
<body>
    <div class="barre">
        <button onclick="window.print()">Imprimer</button>
        <span>{{ count(array_filter($cases)) }} étiquette(s) — planche A4 de 24 étiquettes 70 × 37 mm (marge haute 10 mm). Réglez l'impression sur « Taille réelle / 100 % ».</span>
    </div>
    <div class="planche">
        @foreach ($cases as $e)
            <div class="case">
                @if ($e)
                    <div class="boutique">{{ $boutique }}</div>
                    <div class="nom">{{ $e['nom'] }}</div>
                    @if ($e['sous_titre']) <div class="sous">{{ $e['sous_titre'] }}</div> @endif
                    <div class="bas">
                        <div class="code">
                            {!! $gen->getBarcode($e['code'], $gen::TYPE_CODE_128, 1.2, 34) !!}
                            <span>{{ $e['code'] }}</span>
                        </div>
                        <div class="prix">{{ number_format($e['prix'], 0, ',', ' ') }} <small>KMF</small></div>
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</body>
</html>
