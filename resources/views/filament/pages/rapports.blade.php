@php
    $r = $this->rapport;
    $n = fn ($v) => number_format((float) $v, 0, ',', ' ');
    $max = max(1, $r['par_jour']->max('total'));
@endphp
<x-filament-panels::page>
    {{-- Choix de la période --}}
    <div class="flex flex-wrap items-end gap-2">
        @foreach (\App\Services\RapportService::periodes() as $cle => [$libelle])
            <x-filament::button size="sm" :color="$periode === $cle ? 'primary' : 'gray'" wire:click="choisir('{{ $cle }}')">{{ $libelle }}</x-filament::button>
        @endforeach
        <div class="ms-auto flex items-center gap-2 text-sm">
            <x-filament::input.wrapper><x-filament::input type="date" wire:model.live.debounce.500ms="du" /></x-filament::input.wrapper>
            <span class="text-gray-500">au</span>
            <x-filament::input.wrapper><x-filament::input type="date" wire:model.live.debounce.500ms="au" /></x-filament::input.wrapper>
        </div>
    </div>

    {{-- Chiffres clés --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-filament::section>
            <p class="text-sm text-gray-500">Chiffre d'affaires</p>
            <p class="text-2xl font-bold">{{ $n($r['chiffre_affaires']) }} KMF</p>
            <p class="text-xs text-gray-500">{{ $r['nb_ventes'] }} vente(s) · panier moyen {{ $n($r['panier_moyen']) }} KMF</p>
        </x-filament::section>
        <x-filament::section>
            <p class="text-sm text-gray-500">Marge brute</p>
            <p class="text-2xl font-bold text-success-600">{{ $n($r['marge']) }} KMF</p>
            <p class="text-xs text-gray-500">{{ $r['taux_marge'] !== null ? number_format($r['taux_marge'], 1, ',', ' ').' % du CA' : '—' }} · coût des articles {{ $n($r['cout_marchandises']) }}</p>
        </x-filament::section>
        <x-filament::section>
            <p class="text-sm text-gray-500">Dépenses</p>
            <p class="text-2xl font-bold text-danger-600">{{ $n($r['total_depenses']) }} KMF</p>
            <p class="text-xs text-gray-500">hors achats de marchandises ({{ $n($r['achats_fournisseurs']) }} payés aux fournisseurs)</p>
        </x-filament::section>
        <x-filament::section>
            <p class="text-sm text-gray-500">Résultat (marge − dépenses)</p>
            <p @class(['text-2xl font-bold', 'text-success-600' => $r['resultat'] >= 0, 'text-danger-600' => $r['resultat'] < 0])>{{ $n($r['resultat']) }} KMF</p>
            <p class="text-xs text-gray-500">ce que l'activité a rapporté sur la période</p>
        </x-filament::section>
    </div>

    {{-- Évolution --}}
    <x-filament::section heading="Chiffre d'affaires" :description="$r['du']->format('d/m/Y').' → '.$r['au']->format('d/m/Y')">
        <div class="flex h-48 items-end gap-1">
            @foreach ($r['par_jour'] as $j)
                <div class="group relative flex h-full flex-1 flex-col justify-end" title="{{ $j->libelle }} : {{ $n($j->total) }} KMF">
                    <div class="rounded-t bg-primary-500/80 transition group-hover:bg-primary-600" style="height: {{ max(0, $j->total) / $max * 100 }}%; min-height: {{ $j->total > 0 ? 2 : 0 }}px"></div>
                </div>
            @endforeach
        </div>
        <div class="mt-1 flex justify-between text-xs text-gray-500">
            <span>{{ $r['par_jour']->first()?->libelle }}</span><span>{{ $r['par_jour']->last()?->libelle }}</span>
        </div>
    </x-filament::section>

    <div class="grid gap-6 xl:grid-cols-3">
        <x-filament::section heading="Meilleures ventes" class="xl:col-span-2">
            <table class="w-full text-sm">
                <thead><tr class="border-b border-gray-200 text-left text-xs uppercase text-gray-500 dark:border-white/10">
                    <th class="py-2">Produit</th><th class="py-2 text-right">Qté</th><th class="py-2 text-right">CA</th><th class="py-2 text-right">Marge</th>
                </tr></thead>
                <tbody>
                    @forelse ($r['top_produits'] as $p)
                        <tr class="border-b border-gray-100 dark:border-white/5">
                            <td class="py-2 font-medium">{{ $p->nom }}</td>
                            <td class="py-2 text-right tabular-nums">{{ rtrim(rtrim(number_format($p->quantite, 3, ',', ' '), '0'), ',') }}</td>
                            <td class="py-2 text-right tabular-nums">{{ $n($p->ca) }}</td>
                            <td class="py-2 text-right tabular-nums font-semibold text-success-600">{{ $n($p->marge) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-gray-500">Aucune vente sur la période.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <p class="mt-2 text-xs text-gray-500">Montants avant remise globale du ticket, retours déduits.</p>
        </x-filament::section>

        <div class="space-y-6">
            <x-filament::section heading="Par catégorie">
                @forelse ($r['par_categorie'] as $c)
                    @php $part = $r['par_categorie']->sum('ca') > 0 ? $c->ca / $r['par_categorie']->sum('ca') * 100 : 0; @endphp
                    <div class="mb-3">
                        <div class="flex justify-between text-sm"><span class="font-medium">{{ $c->nom }}</span><span class="tabular-nums">{{ $n($c->ca) }}</span></div>
                        <div class="mt-1 h-2 rounded-full bg-gray-100 dark:bg-white/10"><div class="h-2 rounded-full bg-primary-500" style="width: {{ $part }}%"></div></div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">—</p>
                @endforelse
            </x-filament::section>

            <x-filament::section heading="Argent reçu des clients">
                @forelse ($r['encaissements'] as $e)
                    <div class="flex justify-between py-1 text-sm"><span>{{ $e->nom }}</span><span class="font-semibold tabular-nums">{{ $n($e->total) }} KMF</span></div>
                @empty
                    <p class="text-sm text-gray-500">—</p>
                @endforelse
            </x-filament::section>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <x-filament::section heading="Dépenses par nature">
            @forelse ($r['depenses'] as $d)
                <div class="flex justify-between py-1 text-sm"><span>{{ $d->libelle }}</span><span class="font-semibold tabular-nums">{{ $n($d->total) }} KMF</span></div>
            @empty
                <p class="text-sm text-gray-500">Aucune dépense saisie.</p>
            @endforelse
        </x-filament::section>

        <x-filament::section heading="Par vendeur">
            @forelse ($r['par_vendeur'] as $v)
                <div class="flex justify-between py-1 text-sm"><span>{{ $v->nom }} <span class="text-gray-500">· {{ $v->nb }} vente(s)</span></span><span class="font-semibold tabular-nums">{{ $n($v->ca) }} KMF</span></div>
            @empty
                <p class="text-sm text-gray-500">—</p>
            @endforelse
        </x-filament::section>

        <x-filament::section heading="Situation aujourd'hui">
            <div class="flex justify-between py-1 text-sm"><span>Trésorerie disponible</span><span class="font-semibold tabular-nums">{{ $n($r['tresorerie']) }} KMF</span></div>
            <div class="flex justify-between py-1 text-sm"><span>Stock (au coût d'achat)</span><span class="font-semibold tabular-nums">{{ $n($r['stock_valeur']) }} KMF</span></div>
            <div class="flex justify-between py-1 text-sm"><span>Clients nous doivent</span><span class="font-semibold tabular-nums text-warning-600">{{ $n($r['creances']) }} KMF</span></div>
            <div class="flex justify-between py-1 text-sm"><span>Nous devons aux fournisseurs</span><span class="font-semibold tabular-nums text-danger-600">{{ $n($r['dettes_fournisseurs']) }} KMF</span></div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
