@extends('impression.document')

@section('contenu')
    @php $dev = $commande->devise; @endphp
    @include('impression.partials.lignes', [
        'devise' => $dev,
        'lignes' => $commande->lignes->map(fn ($l) => [
            'designation' => $l->produit->nom, 'reference' => $l->produit->reference,
            'quantite' => $l->quantite, 'prix' => $l->prix_unitaire, 'total' => (float) $l->quantite * (float) $l->prix_unitaire,
        ]),
        'totaux' => [['label' => 'TOTAL', 'montant' => $commande->totalDevise(), 'grand' => true]],
    ])

    <div class="note">
        @if ($commande->date_livraison_prevue)
            <p><span class="b">Livraison souhaitée :</span> {{ $commande->date_livraison_prevue->format('d/m/Y') }}</p>
        @endif
        @if ($commande->notes) <div class="bloc" style="margin-top: 10px"><div class="bloc-titre">Remarques</div>{!! nl2br(e($commande->notes)) !!}</div> @endif
        <p style="margin-top: 10px">Merci de rappeler le numéro <span class="b">{{ $commande->numero }}</span> sur votre facture et vos documents d'expédition.</p>
        <table style="margin-top: 26px"><tr><td class="muted">Commandé par {{ $commande->user->name }}</td><td class="r">Signature et cachet<br><br><br>______________________________</td></tr></table>
    </div>
@endsection
