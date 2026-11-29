<div class="space-y-8">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="etiquette">{{ now()->translatedFormat('l j F Y') }}</p>
            <h1 class="mt-1 text-3xl font-black uppercase tracking-tight text-slate-900">
                Bonjour <span class="text-camy-600">{{ auth()->user()->name }}</span>
            </h1>
        </div>
        @if ($this->session)
            <a href="{{ route('caisse.vente') }}" wire:navigate class="btn-camy px-8 py-4 text-base uppercase tracking-widest">
                <x-heroicon-o-plus-circle class="size-6" /> Nouvelle vente
            </a>
        @endif
    </div>

    @if (! $this->session)
        {{-- ============ OUVERTURE DE CAISSE ============ --}}
        <div class="grid gap-6 lg:grid-cols-5">
            <form wire:submit="ouvrir" class="carte space-y-6 p-8 lg:col-span-3">
                <div class="flex items-center gap-4">
                    <span class="flex size-14 items-center justify-center rounded-2xl bg-gradient-to-br from-camy-400 to-camy-600 text-white shadow-lg shadow-camy-200">
                        <x-heroicon-o-lock-open class="size-7" />
                    </span>
                    <div>
                        <h2 class="text-xl font-black uppercase tracking-tight">Ouvrir la caisse</h2>
                        <p class="text-slate-500">Comptez la monnaie du tiroir avant de commencer.</p>
                    </div>
                </div>

                <div class="grid gap-5 sm:grid-cols-2">
                    <label class="block">
                        <span class="etiquette">Fond de caisse (KMF)</span>
                        <input type="number" min="0" step="500" wire:model="fondInitial" class="champ mt-2 text-2xl font-black" placeholder="0" autofocus>
                        @error('fondInitial') <span class="mt-1 block text-sm font-semibold text-red-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="block">
                        <span class="etiquette">Dépôt utilisé</span>
                        <select wire:model="depotId" class="champ mt-2">
                            @foreach ($depots as $d)
                                <option value="{{ $d->id }}">{{ $d->nom }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>

                <button type="submit" class="btn-camy w-full py-4 text-base uppercase tracking-widest">
                    <x-heroicon-o-book-open class="size-5" /> Ouvrir et commencer à vendre
                </button>
            </form>

            <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-camy-600 to-camy-950 p-8 text-white lg:col-span-2">
                <x-heroicon-s-book-open class="absolute -right-6 -top-6 size-40 text-white/5" />
                <p class="etiquette text-camy-200">Rappel</p>
                <ul class="mt-4 space-y-3 text-sm text-camy-50">
                    <li class="flex gap-2"><x-heroicon-o-check-circle class="size-5 shrink-0 text-camy-300" /> La douchette marche partout sur l'écran de vente.</li>
                    <li class="flex gap-2"><x-heroicon-o-check-circle class="size-5 shrink-0 text-camy-300" /> Notez toujours la référence des paiements MVola / Huri Money.</li>
                    <li class="flex gap-2"><x-heroicon-o-check-circle class="size-5 shrink-0 text-camy-300" /> Le soir : « Clôturer ma caisse » et comptez les espèces.</li>
                </ul>
            </div>
        </div>
    @else
        {{-- ============ CHIFFRES DE MA CAISSE ============ --}}
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <div class="carte relative overflow-hidden p-6">
                <x-heroicon-o-shopping-bag class="absolute -right-3 -top-3 size-24 text-camy-50" />
                <p class="etiquette relative">Ventes de ma caisse</p>
                <p class="chiffre relative mt-2 text-4xl text-slate-900">{{ $stats['nb'] }}</p>
                <p class="relative mt-3 text-xs font-bold text-slate-400">depuis {{ $this->session->ouverte_le->format('H:i') }}</p>
            </div>
            <div class="carte relative overflow-hidden p-6">
                <x-heroicon-o-banknotes class="absolute -right-3 -top-3 size-24 text-emerald-50" />
                <p class="etiquette relative">Espèces dans le tiroir</p>
                <p class="chiffre relative mt-2 text-3xl text-emerald-600"><x-caisse.kmf :montant="$stats['especes']" /></p>
                <p class="relative mt-3 text-xs font-bold text-slate-400">fond de caisse compris</p>
            </div>
            <div class="carte relative overflow-hidden p-6">
                <x-heroicon-o-device-phone-mobile class="absolute -right-3 -top-3 size-24 text-amber-50" />
                <p class="etiquette relative">Mobile money</p>
                <p class="chiffre relative mt-2 text-3xl text-amber-600"><x-caisse.kmf :montant="$stats['mobile']" /></p>
                <p class="relative mt-3 text-xs font-bold text-slate-400">Huri Money + MVola</p>
            </div>
            <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-camy-500 to-camy-950 p-6 text-white shadow-xl shadow-camy-200">
                <x-heroicon-s-book-open class="absolute -right-4 -top-4 size-28 text-white/10" />
                <p class="etiquette relative text-camy-200">Chiffre d'affaires</p>
                <p class="chiffre relative mt-2 text-3xl"><x-caisse.kmf :montant="$stats['ca']" /></p>
                @if ($stats['credit'] > 0)
                    <p class="relative mt-3 inline-flex rounded-lg bg-white/10 px-2 py-1 text-xs font-bold text-or">dont <x-caisse.kmf :montant="$stats['credit']" class="ml-1" /> à crédit</p>
                @else
                    <p class="relative mt-3 text-xs font-bold text-camy-200">tout est encaissé</p>
                @endif
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            {{-- Dernières ventes --}}
            <div class="carte overflow-hidden lg:col-span-2">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-5">
                    <div class="flex items-center gap-3">
                        <span class="rounded-lg bg-camy-600 p-2 text-white"><x-heroicon-o-list-bullet class="size-5" /></span>
                        <h2 class="text-lg font-black uppercase tracking-tight">Dernières ventes</h2>
                    </div>
                    <a href="{{ route('caisse.ventes') }}" wire:navigate class="text-xs font-black uppercase tracking-widest text-slate-400 hover:text-camy-600">Tout voir</a>
                </div>
                @forelse ($ventes as $v)
                    <a href="{{ route('caisse.ventes.show', $v) }}" wire:navigate class="flex items-center justify-between gap-4 border-b border-slate-50 px-6 py-4 transition hover:bg-camy-50/40">
                        <div class="flex items-center gap-3">
                            <span class="flex size-9 items-center justify-center rounded-full bg-camy-100 text-xs font-black text-camy-700">{{ mb_strtoupper(mb_substr($v->client->nom, 0, 1)) }}</span>
                            <div>
                                <p class="font-black text-slate-800">{{ $v->numero }}</p>
                                <p class="text-xs font-semibold text-slate-400">{{ $v->created_at->format('H:i') }} · {{ $v->client->nom }}</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-4">
                            <x-caisse.statut-vente :vente="$v" />
                            <x-caisse.kmf :montant="$v->total" class="font-black text-slate-900" />
                        </div>
                    </a>
                @empty
                    <div class="px-6 py-14 text-center text-slate-400">
                        <x-heroicon-o-inbox class="mx-auto mb-2 size-10 opacity-40" />
                        Aucune vente pour l'instant.
                    </div>
                @endforelse
            </div>

            {{-- Raccourcis --}}
            <div class="space-y-4">
                <a href="{{ route('caisse.clients') }}" wire:navigate class="carte flex items-center gap-4 p-5 transition hover:ring-2 hover:ring-camy-200">
                    <span class="flex size-12 items-center justify-center rounded-2xl bg-amber-50 text-amber-600"><x-heroicon-o-credit-card class="size-6" /></span>
                    <div class="flex-1">
                        <p class="font-black">Ventes à crédit</p>
                        <p class="text-sm text-slate-500">{{ $creditsClients }} vente(s) avec un reste à payer</p>
                    </div>
                    <x-heroicon-o-chevron-right class="size-5 text-slate-300" />
                </a>
                <button type="button" onclick="window.open('{{ route('caisse.affichage') }}', 'affichage-client', 'popup,width=1280,height=800')"
                        class="carte flex w-full items-center gap-4 p-5 text-left transition hover:ring-2 hover:ring-camy-200">
                    <span class="flex size-12 items-center justify-center rounded-2xl bg-camy-50 text-camy-600"><x-heroicon-o-tv class="size-6" /></span>
                    <div class="flex-1">
                        <p class="font-black">Affichage client</p>
                        <p class="text-sm text-slate-500">Ouvrir sur le 2ᵉ écran</p>
                    </div>
                    <x-heroicon-o-arrow-top-right-on-square class="size-5 text-slate-300" />
                </button>
                <a href="{{ route('caisse.cloture') }}" wire:navigate class="carte flex items-center gap-4 p-5 transition hover:ring-2 hover:ring-red-200">
                    <span class="flex size-12 items-center justify-center rounded-2xl bg-red-50 text-red-600"><x-heroicon-o-lock-closed class="size-6" /></span>
                    <div class="flex-1">
                        <p class="font-black">Clôturer ma caisse</p>
                        <p class="text-sm text-slate-500">Compter les espèces, rapport du jour</p>
                    </div>
                    <x-heroicon-o-chevron-right class="size-5 text-slate-300" />
                </a>
            </div>
        </div>
    @endif
</div>
