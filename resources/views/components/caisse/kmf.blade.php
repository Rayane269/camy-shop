@props(['montant'])
<span {{ $attributes->merge(['class' => 'tabular-nums whitespace-nowrap']) }}>{{ number_format((float) $montant, 0, ',', ' ') }}<span class="ml-1 text-[0.6em] font-bold opacity-60">KMF</span></span>
