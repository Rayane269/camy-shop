@extends('impression.document')

@section('contenu')
    @include('impression.partials.lignes', [
        'lignes' => $devis->lignes->map(fn ($l) => [
            'designation' => $l->designation, 'reference' => $l->produit?->reference,
            'quantite' => $l->quantite, 'prix' => $l->prix_unitaire, 'total' => $l->total,
        ]),
        'totaux' => array_values(array_filter([
            (float) $devis->remise > 0 ? ['label' => 'Sous-total', 'montant' => $devis->sous_total] : null,
            (float) $devis->remise > 0 ? ['label' => 'Remise', 'montant' => -$devis->remise] : null,
            ['label' => 'TOTAL', 'montant' => $devis->total, 'grand' => true],
        ])),
    ])

    <div class="note">
        <p class="b">Arrêtée la présente facture proforma à la somme de {{ number_format((float) $devis->total, 0, ',', ' ') }} francs comoriens.</p>
        @if ($devis->conditions)
            <div class="bloc" style="margin-top: 10px">
                <div class="bloc-titre">Conditions</div>
                {!! nl2br(e($devis->conditions)) !!}
            </div>
        @endif
        <table style="margin-top: 26px">
            <tr>
                <td style="width: 50%" class="muted">Établi par {{ $devis->user->name }}</td>
                <td class="r">Bon pour accord (date, signature et cachet du client)<br><br><br>______________________________</td>
            </tr>
        </table>
    </div>
@endsection
