<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-black uppercase tracking-tight text-slate-900">Nos <span class="text-camy-600">clients</span></h1>
        <button type="button" wire:click="$toggle('formulaire')" class="btn-sombre text-xs uppercase tracking-widest"><x-heroicon-o-user-plus class="size-4" /> Nouveau client</button>
    </div>

    @if ($formulaire)
        <form wire:submit="creer" class="carte grid gap-4 p-6 md:grid-cols-6">
            <label class="block md:col-span-2"><span class="etiquette">Nom</span>
                <input type="text" wire:model="nom" class="champ mt-2" autofocus>
                @error('nom') <span class="text-sm font-semibold text-red-600">{{ $message }}</span> @enderror</label>
            <label class="block md:col-span-2"><span class="etiquette">Téléphone / WhatsApp</span>
                <input type="tel" wire:model="telephone" class="champ mt-2" placeholder="+269 3xx xx xx">
                @error('telephone') <span class="text-sm font-semibold text-red-600">{{ $message }}</span> @enderror</label>
            <label class="block md:col-span-2"><span class="etiquette">Type</span>
                <select wire:model="type" class="champ mt-2">@foreach ($types as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></label>
            <label class="block md:col-span-3"><span class="etiquette">Île</span>
                <select wire:model="ile" class="champ mt-2">@foreach ($iles as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></label>
            <label class="block md:col-span-3"><span class="etiquette">Ville / village</span>
                <input type="text" wire:model="localite" class="champ mt-2"></label>
            <div class="flex justify-end gap-2 md:col-span-6">
                <button type="button" wire:click="$set('formulaire', false)" class="btn-clair">Annuler</button>
                <button type="submit" class="btn-camy">Enregistrer</button>
            </div>
        </form>
    @endif

    <div class="carte overflow-hidden">
        <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
            <div class="relative min-w-64 flex-1">
                <x-heroicon-o-magnifying-glass class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-slate-400" />
                <input type="text" wire:model.live.debounce.300ms="recherche" class="champ py-2.5 pl-12" placeholder="Nom ou téléphone…">
            </div>
            <label class="flex items-center gap-2 rounded-xl bg-amber-50 px-3 py-2 text-xs font-black uppercase tracking-wider text-amber-700">
                <input type="checkbox" wire:model.live="avecCredit" class="size-4 rounded border-amber-300 text-amber-600"> Doivent de l'argent
            </label>
        </div>
        <table class="min-w-full text-sm">
            <thead><tr class="bg-slate-50/60 text-left">
                <th class="etiquette px-6 py-3">Client</th><th class="etiquette px-6 py-3">Téléphone</th>
                <th class="etiquette px-6 py-3">Type</th><th class="etiquette px-6 py-3 text-right">Reste dû</th><th></th>
            </tr></thead>
            <tbody class="divide-y divide-slate-50">
                @forelse ($clients as $c)
                    <tr wire:key="c-{{ $c->id }}" class="hover:bg-camy-50/30">
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-3">
                                <span class="flex size-9 items-center justify-center rounded-full bg-camy-100 text-xs font-black text-camy-700">{{ mb_strtoupper(mb_substr($c->nom, 0, 1)) }}</span>
                                <div><p class="font-bold">{{ $c->nom }}</p><p class="text-xs text-slate-400">{{ $c->localite }}</p></div>
                            </div>
                        </td>
                        <td class="px-6 py-4 font-semibold text-slate-600">{{ $c->telephone ?? '—' }}</td>
                        <td class="px-6 py-4"><span class="badge {{ $c->type === \App\Enums\TypeClient::Particulier ? 'bg-slate-100 text-slate-500' : 'bg-camy-600 text-white' }}">{{ $c->type->label() }}</span></td>
                        <td class="px-6 py-4 text-right">
                            @if ((float) $c->encours > 0) <x-caisse.kmf :montant="$c->encours" class="font-black text-red-600" /> @else <span class="text-slate-300">—</span> @endif
                        </td>
                        <td class="px-6 py-4 text-right">
                            <a href="{{ route('caisse.ventes', ['q' => $c->telephone ?: $c->nom, 'filtre' => (float) $c->encours > 0 ? 'credit' : 'tout']) }}" wire:navigate class="text-xs font-black uppercase tracking-widest text-camy-600 hover:underline">Ventes</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-6 py-14 text-center text-slate-400">Aucun client.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="border-t border-slate-100 px-6 py-4">{{ $clients->links() }}</div>
    </div>
</div>
