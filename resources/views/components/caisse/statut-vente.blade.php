@props(['vente'])
@php
    $statut = $vente->statut;
    $classes = match ($statut) {
        'Payée' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'Partielle', 'À crédit' => 'bg-amber-50 text-amber-700 ring-amber-200',
        default => 'bg-slate-100 text-slate-500 ring-slate-200',
    };
@endphp
<span class="badge ring-1 {{ $classes }}">{{ $statut }}</span>
