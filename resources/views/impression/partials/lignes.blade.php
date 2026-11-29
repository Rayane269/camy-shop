{{-- $lignes : [['designation','reference'?,'quantite','unite'?,'prix','total']], $totaux : [['label','montant','grand'?]], $devise? --}}
@php
    $dev = $devise ?? 'KMF';
    $dec = $dev === 'KMF' ? 0 : 2;
    $n = fn ($v, $d = null) => number_format((float) $v, $d ?? $dec, ',', ' ');
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', ' '), '0'), ',');
@endphp
<table class="lignes">
    <thead>
        <tr>
            <th style="width: 52%">Désignation</th>
            <th class="r" style="width: 12%">Qté</th>
            <th class="r" style="width: 18%">Prix unit. ({{ $dev }})</th>
            <th class="r" style="width: 18%">Total ({{ $dev }})</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($lignes as $l)
            <tr>
                <td>
                    {{ $l['designation'] }}
                    @if (! empty($l['reference'])) <br><span class="muted" style="font-size: 8.5px">Réf. {{ $l['reference'] }}</span> @endif
                </td>
                <td class="r">{{ $q($l['quantite']) }}@if (! empty($l['unite'])) <span class="muted">{{ $l['unite'] }}</span>@endif</td>
                <td class="r">{{ $n($l['prix']) }}</td>
                <td class="r b">{{ $n($l['total']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table style="margin-top: 10px">
    <tr>
        <td style="width: 52%"></td>
        <td>
            <table class="totaux">
                @foreach ($totaux as $t)
                    <tr @class(['grand' => $t['grand'] ?? false])>
                        <td>{{ $t['label'] }}</td>
                        <td class="r">{{ isset($t['texte']) ? $t['texte'] : $n($t['montant'], $t['decimales'] ?? null).' '.($t['devise'] ?? $dev) }}</td>
                    </tr>
                @endforeach
            </table>
        </td>
    </tr>
</table>
