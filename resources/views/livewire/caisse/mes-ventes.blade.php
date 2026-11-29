<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-black uppercase tracking-tight text-slate-900">Mes <span class="text-camy-600">ventes</span></h1>
        <a href="{{ route('caisse.vente') }}" wire:navigate class="btn-sombre uppercase tracking-widest text-xs"><x-heroicon-o-plus class="size-4" /> Nouvelle vente</a>
    </div>

    <div class="carte overflow-hidden">
        <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
            <div class="relative min-w-64 flex-1">
                <x-heroicon-o-magnifying-glass class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-slate-400" />
                <input type="text" wire:model.live.debounce.300ms="recherche" class="champ py-2.5 pl-12" placeholder="N° de ticket, nom ou téléphone du client…">
            </div>
            <div class="flex rounded-xl bg-slate-100 p-1">
                @foreach (['jour' => "Aujourd'hui", 'session' => 'Ma caisse', 'credit' => 'À crédit', 'tout' => 'Tout'] as $val => $label)
                    <button type="button" wire:click="$set('filtre', '{{ $val }}')"
                            @class(['rounded-lg px-3 py-1.5 text-xs font-black uppercase tracking-wider', 'bg-white text-camy-700 shadow' => $filtre === $val, 'text-slate-500' => $filtre !== $val])>{{ $label }}</button>
                @endforeach
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="bg-slate-50/60 text-left">
                        <th class="etiquette px-6 py-3">Ticket</th>
                        <th class="etiquette px-6 py-3">Client</th>
                        <th class="etiquette px-6 py-3 text-right">Total</th>
                        <th class="etiquette px-6 py-3 text-right">Reste dû</th>
                        <th class="etiquette px-6 py-3 text-center">Statut</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">
                    @forelse ($ventes as $v)
                        <tr wire:key="v-{{ $v->id }}" class="hover:bg-camy-50/30">
                            <td class="px-6 py-4">
                                <p class="font-black text-slate-800">{{ $v->numero }}</p>
                                <p class="text-xs font-semibold text-slate-400">{{ $v->created_at->format('d/m/Y H:i') }}</p>
                            </td>
                            <td class="px-6 py-4 font-semibold text-slate-700">{{ $v->client->nom }}</td>
                            <td class="px-6 py-4 text-right"><x-caisse.kmf :montant="$v->total" class="font-black" /></td>
                            <td class="px-6 py-4 text-right">
                                @if ($v->resteDu() > 0)
                                    <x-caisse.kmf :montant="$v->resteDu()" class="font-black text-red-600" />
                                @else
                                    <span class="text-slate-300">—</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-center"><x-caisse.statut-vente :vente="$v" /></td>
                            <td class="px-6 py-4 text-right">
                                <a href="{{ route('caisse.ventes.show', $v) }}" wire:navigate class="inline-flex size-9 items-center justify-center rounded-lg border border-slate-200 text-slate-400 hover:border-camy-200 hover:text-camy-600">
                                    <x-heroicon-o-eye class="size-4" />
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-6 py-14 text-center text-slate-400">Aucune vente.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-100 px-6 py-4">{{ $ventes->links() }}</div>
    </div>
</div>
