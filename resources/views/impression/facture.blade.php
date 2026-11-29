@extends('impression.document')

@section('contenu')
    @php
        $totaux = [];
        if ((float) $vente->remise > 0) {
            $totaux[] = ['label' => 'Sous-total', 'montant' => $vente->sous_total];
            $totaux[] = ['label' => 'Remise'.($vente->remise_pourcentage ? ' '.rtrim(rtrim(number_format((float) $vente->remise_pourcentage, 2, ',', ''), '0'), ',').' %' : ''), 'montant' => -$vente->remise];
        }
        $totaux[] = ['label' => 'TOTAL', 'montant' => $vente->total, 'grand' => true];
        if ((float) $vente->total_retourne > 0) {
            $totaux[] = ['label' => 'Avoirs (retours)', 'montant' => -$vente->total_retourne];
        }
        if ($vente->payeNet() > 0) {
            $totaux[] = ['label' => 'Déjà payé', 'montant' => -$vente->payeNet()];
        }
        $totaux[] = ['label' => 'RESTE À PAYER', 'montant' => $vente->resteDu(), 'grand' => $vente->resteDu() > 0];
    @endphp

    @include('impression.partials.lignes', [
        'lignes' => $vente->lignes->map(fn ($l) => [
            'designation' => $l->designation, 'reference' => $l->produit?->reference,
            'quantite' => $l->quantite, 'prix' => $l->prix_unitaire, 'total' => $l->total,
        ]),
        'totaux' => $totaux,
    ])

    <div class="note">
        <p class="b">Arrêtée la présente facture à la somme de {{ number_format((float) $vente->total, 0, ',', ' ') }} francs comoriens.</p>

        @if ($vente->paiements->isNotEmpty())
            <div class="bloc" style="margin-top: 10px">
                <div class="bloc-titre">Paiements reçus</div>
                @foreach ($vente->paiements as $p)
                    {{ $p->created_at->format('d/m/Y') }} — {{ $p->mode->label() }}@if ($p->reference) (réf. {{ $p->reference }})@endif :
                    <span class="b">{{ number_format((float) $p->montant, 0, ',', ' ') }} KMF</span><br>
                @endforeach
            </div>
        @endif

        @if ($vente->resteDu() > 0)
            <p style="margin-top: 10px">
                <span class="b">Paiement attendu avant le {{ $vente->date_echeance?->format('d/m/Y') ?? '—' }}</span>
                — espèces, MVola, Huri Money, virement ou chèque.
                @if (config('boutique.banque')) <br>{{ config('boutique.banque') }} @endif
            </p>
        @else
            <p style="margin-top: 10px"><span class="badge" style="background:#dcfce7;color:#166534">FACTURE ACQUITTÉE</span></p>
        @endif
        @if ($vente->notes) <p class="muted">{{ $vente->notes }}</p> @endif
        <p class="muted" style="margin-top: 14px">Les articles livrés restent la propriété de la librairie jusqu'au paiement complet de la facture.</p>
    </div>
@endsection
