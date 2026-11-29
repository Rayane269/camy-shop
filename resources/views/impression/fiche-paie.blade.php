@extends('impression.document')

@section('contenu')
    @php $n = fn ($v) => number_format((float) $v, 0, ',', ' '); @endphp
    <table class="lignes">
        <thead><tr><th>Élément</th><th class="r">Montant (KMF)</th></tr></thead>
        <tbody>
            <tr><td>Salaire de base</td><td class="r">{{ $n($paie->salaire_base) }}</td></tr>
            @if ((float) $paie->retenue_absences)
                <tr><td>Retenue pour absence ({{ rtrim(rtrim(number_format((float) $paie->jours_absence, 1, ',', ''), '0'), ',') }} jour(s))</td><td class="r">−{{ $n($paie->retenue_absences) }}</td></tr>
            @endif
            @if ((float) $paie->primes)
                <tr><td>Prime{{ $paie->motif_primes ? ' : '.$paie->motif_primes : '' }}</td><td class="r">+{{ $n($paie->primes) }}</td></tr>
            @endif
            @foreach ($avances as $a)
                <tr><td>Avance du {{ $a->date->format('d/m/Y') }}{{ $a->motif ? ' ('.$a->motif.')' : '' }}</td><td class="r">−{{ $n($a->montant) }}</td></tr>
            @endforeach
        </tbody>
    </table>
    <table style="margin-top: 10px"><tr><td style="width: 55%"></td><td>
        <table class="totaux"><tr class="grand"><td>NET {{ $paie->estPayee() ? 'VERSÉ' : 'À PAYER' }}</td><td class="r">{{ $n($paie->net) }} KMF</td></tr></table>
    </td></tr></table>

    <p class="note">
        @if ($paie->estPayee())
            Payé le {{ $paie->payee_le->format('d/m/Y') }} ({{ $paie->compte?->nom }}).
        @else
            Fiche provisoire : salaire non encore versé.
        @endif
    </p>

    <table style="margin-top: 40px"><tr>
        <td style="width: 50%" class="c">L'employeur<br><br><br>________________________</td>
        <td style="width: 50%" class="c">L'employé(e), « reçu la somme ci-dessus »<br><br><br>________________________</td>
    </tr></table>
@endsection
