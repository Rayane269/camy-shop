@extends('impression.document')

@section('contenu')
    @php
        $n = fn ($v) => number_format((float) $v, 0, ',', ' ');
        $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', ' '), '0'), ',');
        $total = 0;
        $totalFacultatif = 0;
    @endphp
    <table class="lignes">
        <thead>
            <tr>
                <th style="width: 5%"></th>
                <th style="width: 55%">Article</th>
                <th class="r" style="width: 10%">Qté</th>
                <th class="r" style="width: 15%">Prix unit. (KMF)</th>
                <th class="r" style="width: 15%">Total (KMF)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($liste->lignes as $l)
                @php
                    $prix = $l->produit ? (float) $l->produit->prixUnitaire((float) $l->quantite) : null;
                    $ligneTotal = $prix !== null ? round((float) $l->quantite * $prix) : null;
                    if ($ligneTotal !== null) { $l->facultatif ? $totalFacultatif += $ligneTotal : $total += $ligneTotal; }
                @endphp
                <tr>
                    <td style="font-size: 14px">☐</td>
                    <td>
                        {{ $l->designation }}
                        @if ($l->facultatif) <span class="muted">(facultatif)</span> @endif
                        @if ($l->produit && $l->produit->nom !== $l->designation) <br><span class="muted" style="font-size: 8.5px">{{ $l->produit->nom }}@if ($l->produit->sous_titre) — {{ $l->produit->sous_titre }}@endif</span> @endif
                    </td>
                    <td class="r">{{ $q($l->quantite) }}</td>
                    <td class="r">{{ $prix !== null ? $n($prix) : '—' }}</td>
                    <td class="r b">{{ $ligneTotal !== null ? $n($ligneTotal) : 'non vendu' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table style="margin-top: 10px"><tr><td style="width: 52%"></td><td>
        <table class="totaux">
            <tr class="grand"><td>LISTE COMPLÈTE</td><td class="r">{{ $n($total) }} KMF</td></tr>
            @if ($totalFacultatif > 0)
                <tr><td>Articles facultatifs</td><td class="r">+ {{ $n($totalFacultatif) }} KMF</td></tr>
            @endif
        </table>
    </td></tr></table>

    <div class="note">
        @if ($liste->notes) <p class="b">{{ $liste->notes }}</p> @endif
        <p>Apportez cette liste à la librairie : nous préparons tout le colis. Réservation possible avec un acompte, solde au retrait.</p>
        <p class="muted">Prix indicatifs au {{ now()->format('d/m/Y') }}, sous réserve de disponibilité. Écoles et revendeurs : nous consulter pour le prix gros.</p>
    </div>
@endsection
