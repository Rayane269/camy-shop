{{--
    Gabarit des documents A4 (devis, facture, bon de commande, relevé).
    Construit en tableaux pour être rendu à l'identique par le navigateur ET par dompdf (PDF).
    Variables : $titre, $numero, $date, $infos (lignes sous le numéro), $destinataire (titre + lignes), $pdf
--}}
@php
    $b = config('boutique');
    $logo = 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/logo.png')));
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $titre }} {{ $numero }}</title>
    <style>
        @page { size: A4; margin: 14mm 14mm 18mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 10.5px; color: #1e293b; margin: 0; line-height: 1.45; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; }
        .r { text-align: right; }
        .c { text-align: center; }
        .b { font-weight: bold; }
        .muted { color: #64748b; }
        .bleu { color: #254a85; }
        .entete td { padding: 0; }
        .doc-titre { font-size: 22px; font-weight: bold; color: #254a85; letter-spacing: 1px; text-transform: uppercase; }
        .bande { height: 4px; background: #ca9853; margin: 10px 0 14px; }
        .bloc { border: 1px solid #dbeafe; border-radius: 6px; padding: 10px 12px; background: #f8fbff; }
        .bloc-titre { font-size: 8.5px; font-weight: bold; color: #64748b; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 4px; }
        .lignes { margin-top: 16px; }
        .lignes th { background: #254a85; color: #fff; font-size: 9px; text-transform: uppercase; letter-spacing: .5px; padding: 7px 8px; text-align: left; }
        .lignes td { padding: 7px 8px; border-bottom: 1px solid #e2e8f0; }
        .lignes tr:nth-child(even) td { background: #f8fafc; }
        .totaux td { padding: 5px 8px; }
        .totaux .grand td { background: #254a85; color: #fff; font-size: 13px; font-weight: bold; padding: 9px 8px; }
        .note { margin-top: 18px; font-size: 9.5px; }
        .pied { position: fixed; bottom: -10mm; left: 0; right: 0; text-align: center; font-size: 8px; color: #94a3b8; border-top: 1px solid #e2e8f0; padding-top: 4px; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 9px; font-weight: bold; }
        .actions { margin: 0 0 14px; font-family: Arial, sans-serif; }
        .actions a, .actions button { display: inline-block; padding: 7px 14px; margin-right: 6px; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; text-decoration: none; font-size: 12px; cursor: pointer; }
        .actions .principal { background: #254a85; color: #fff; border-color: #254a85; }
        @media screen { body { max-width: 210mm; margin: 16px auto; padding: 14mm; background: #fff; box-shadow: 0 0 12px rgba(0,0,0,.12); } html { background: #e2e8f0; } }
        @media print { .actions { display: none; } }
    </style>
</head>
<body>
    @unless ($pdf ?? false)
        <div class="actions">
            <button class="principal" onclick="window.print()">🖨 Imprimer</button>
            <a href="{{ request()->fullUrlWithQuery(['pdf' => 1]) }}">⬇ Télécharger le PDF</a>
        </div>
    @endunless

    <table class="entete">
        <tr>
            <td style="width: 55%">
                <img src="{{ $logo }}" style="height: 84px" alt="Librairie Camy">
                <div style="margin-top: 6px" class="muted">
                    {{ $b['activite'] }}<br>
                    {{ $b['adresse'] }}<br>
                    Tél : {{ $b['telephone'] }} · {{ $b['email'] }}<br>
                    @if ($b['nif']) NIF : {{ $b['nif'] }} @endif
                </div>
            </td>
            <td class="r">
                <div class="doc-titre">{{ $titre }}</div>
                <div style="font-size: 13px" class="b">N° {{ $numero }}</div>
                <div class="muted">Date : {{ $date }}</div>
                @foreach ($infos ?? [] as $info)
                    <div>{!! $info !!}</div>
                @endforeach
            </td>
        </tr>
    </table>

    <div class="bande"></div>

    <table>
        <tr>
            <td style="width: 50%; padding-right: 8px">
                @isset($objet)
                    <div class="bloc" style="height: 100%">
                        <div class="bloc-titre">Objet</div>
                        <div class="b" style="font-size: 12px">{{ $objet }}</div>
                    </div>
                @endisset
            </td>
            <td style="width: 50%; padding-left: 8px">
                @if (! empty($destinataire))
                    <div class="bloc">
                        <div class="bloc-titre">{{ $destinataire['titre'] }}</div>
                        <div class="b" style="font-size: 12px">{{ $destinataire['nom'] }}</div>
                        @foreach ($destinataire['lignes'] ?? [] as $ligne)
                            @if ($ligne) <div>{{ $ligne }}</div> @endif
                        @endforeach
                    </div>
                @endif
            </td>
        </tr>
    </table>

    @yield('contenu')

    <div class="pied">
        {{ $b['nom'] }} — {{ $b['adresse'] }} — {{ $b['telephone'] }}@if ($b['site']) — {{ $b['site'] }}@endif
        @if ($b['banque']) <br>{{ $b['banque'] }} @endif
    </div>
</body>
</html>
