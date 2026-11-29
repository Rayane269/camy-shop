@extends('impression.document')

@section('contenu')
    @php $n = fn ($v) => number_format((float) $v, 0, ',', ' '); $totalDu = $ventes->sum(fn ($v) => $v->resteDu()); @endphp
    <table class="lignes">
        <thead>
            <tr><th>Facture / ticket</th><th>Date</th><th>Échéance</th><th class="r">Montant</th><th class="r">Payé</th><th class="r">Reste dû</th></tr>
        </thead>
        <tbody>
            @forelse ($ventes as $v)
                <tr>
                    <td class="b">{{ $v->numero }}</td>
                    <td>{{ $v->created_at->format('d/m/Y') }}</td>
                    <td @if ($v->enRetard()) style="color:#b91c1c;font-weight:bold" @endif>{{ $v->date_echeance?->format('d/m/Y') ?? '—' }}</td>
                    <td class="r">{{ $n($v->netAPayer()) }}</td>
                    <td class="r">{{ $n($v->payeNet()) }}</td>
                    <td class="r b">{{ $n($v->resteDu()) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="c muted">Aucune somme due. Merci de votre fidélité !</td></tr>
            @endforelse
        </tbody>
    </table>
    <table style="margin-top: 10px"><tr><td style="width: 55%"></td><td>
        <table class="totaux">
            <tr class="grand"><td>TOTAL DÛ</td><td class="r">{{ $n($totalDu) }} KMF</td></tr>
            @if (($acompte ?? 0) > 0.009)
                <tr><td>Acompte / avoir disponible</td><td class="r">{{ $n($acompte) }} KMF</td></tr>
            @endif
        </table>
    </td></tr></table>
    <div class="note">
        <p>Merci de régler ces sommes au magasin (espèces, MVola, Huri Money) ou par virement.@if (config('boutique.banque')) {{ config('boutique.banque') }}@endif</p>
        <p class="muted">Si vous avez déjà effectué le paiement, merci de ne pas tenir compte de ce relevé.</p>
    </div>
@endsection
