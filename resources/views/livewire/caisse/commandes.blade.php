@php $kmf = fn ($v) => number_format((float) $v, 0, ',', ' '); @endphp
<div class="space-y-6" data-douchette="scanner">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black uppercase tracking-tight text-slate-900">Commandes <span class="text-camy-600">clients</span></h1>
            <p class="text-sm text-slate-500">Réservations de manuels, colis de rentrée. Scannez le reçu d'acompte pour livrer.</p>
        </div>
        <a href="{{ route('caisse.vente') }}" wire:navigate class="btn-sombre text-xs uppercase tracking-widest"><x-heroicon-o-plus class="size-4" /> Nouvelle commande (depuis la vente)</a>
    </div>

    <div class="carte overflow-hidden">
        <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 p-4">
            <div class="relative min-w-64 flex-1">
                <x-heroicon-o-magnifying-glass class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-slate-400" />
                <input type="text" wire:model.live.debounce.300ms="recherche" wire:keydown.enter="scanner" class="champ py-2.5 pl-12" placeholder="N° de commande, nom ou téléphone du client…">
            </div>
            <div class="flex rounded-xl bg-slate-100 p-1">
                @foreach (['ouvertes' => 'En cours', 'pretes' => 'Prêtes', 'toutes' => 'Toutes'] as $val => $label)
                    <button type="button" wire:click="$set('filtre', '{{ $val }}')"
                            @class(['rounded-lg px-3 py-1.5 text-xs font-black uppercase tracking-wider', 'bg-white text-camy-700 shadow' => $filtre === $val, 'text-slate-500' => $filtre !== $val])>{{ $label }}</button>
                @endforeach
            </div>
        </div>

        <div class="divide-y divide-slate-100">
            @forelse ($commandes as $c)
                @php $verse = $c->acompteVerse(); $reste = $c->resteAPayer(); $whatsapp = $c->statut === \App\Enums\StatutCommandeClient::Prete ? $messages->url('commande_prete', $c) : null; @endphp
                <div wire:key="c-{{ $c->id }}" class="p-5">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p class="flex items-center gap-2 font-black text-slate-800">
                                {{ $c->numero }}
                                <span class="badge {{ match ($c->statut) { \App\Enums\StatutCommandeClient::Prete => 'bg-camy-600 text-white', \App\Enums\StatutCommandeClient::EnCours => 'bg-amber-100 text-amber-800', \App\Enums\StatutCommandeClient::Livree => 'bg-emerald-100 text-emerald-700', default => 'bg-slate-100 text-slate-500' } }}">{{ $c->statut->label() }}</span>
                            </p>
                            <p class="font-semibold text-slate-700">{{ $c->client->nom }} <span class="text-sm font-normal text-slate-500">{{ $c->client->telephone }}</span></p>
                            <p class="text-xs text-slate-400">
                                Le {{ $c->created_at->format('d/m/Y') }}@if ($c->date_prevue) · prévue le {{ $c->date_prevue->format('d/m/Y') }}@endif
                                @if ($c->notes) · {{ $c->notes }} @endif
                            </p>
                        </div>
                        <div class="grid grid-cols-3 gap-4 text-right text-sm">
                            <div><p class="etiquette">Total</p><p class="font-black">{{ $kmf($c->total) }}</p></div>
                            <div><p class="etiquette">Versé</p><p class="font-black text-emerald-600">{{ $kmf($verse) }}</p></div>
                            <div><p class="etiquette">Reste</p><p class="font-black {{ $reste > 0 ? 'text-red-600' : 'text-slate-400' }}">{{ $kmf($reste) }}</p></div>
                        </div>
                    </div>

                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        @if ($c->statut->ouverte())
                            <a href="{{ route('caisse.vente', ['commande' => $c->id]) }}" wire:navigate class="btn-camy py-1.5 text-xs"><x-heroicon-o-truck class="size-4" /> Livrer</a>
                            <button type="button" wire:click="ouvrirAcompte({{ $c->id }})" class="btn-clair py-1.5 text-xs"><x-heroicon-o-banknotes class="size-4" /> Verser un acompte</button>
                            @if ($c->statut === \App\Enums\StatutCommandeClient::EnCours)
                                <button type="button" wire:click="marquerPrete({{ $c->id }})" class="btn-clair py-1.5 text-xs"><x-heroicon-o-check class="size-4" /> Prête</button>
                            @endif
                            @if ($whatsapp)
                                <a href="{{ $whatsapp }}" target="_blank" class="btn py-1.5 text-xs bg-emerald-600 text-white hover:bg-emerald-700"><x-heroicon-o-chat-bubble-left-right class="size-4" /> WhatsApp</a>
                            @endif
                            <button type="button" wire:click="annuler({{ $c->id }})" wire:confirm="Annuler la commande {{ $c->numero }} ? L'acompte restera au client." class="ml-auto text-xs font-black uppercase tracking-widest text-slate-400 hover:text-red-600">Annuler</button>
                        @elseif ($c->statut === \App\Enums\StatutCommandeClient::Annulee && $c->client->soldeAcompte() > 0)
                            <button type="button" wire:click="rendreAcompte({{ $c->client_id }})" wire:confirm="Rendre {{ $kmf($c->client->soldeAcompte()) }} KMF en espèces à {{ $c->client->nom }} ?" class="btn-danger py-1.5 text-xs">
                                Rendre l'acompte ({{ $kmf($c->client->soldeAcompte()) }} KMF)
                            </button>
                        @elseif ($c->vente_id)
                            <a href="{{ route('caisse.ventes.show', $c->vente_id) }}" wire:navigate class="btn-clair py-1.5 text-xs">Voir la vente</a>
                        @endif
                        @if ($dernier = $c->acomptes->last())
                            <button type="button" wire:click="reimprimer({{ $dernier->id }})" class="btn-clair py-1.5 text-xs"><x-heroicon-o-printer class="size-4" /> Reçu</button>
                        @endif
                    </div>

                    @if ($acompteSur === $c->id)
                        <form wire:submit="verserAcompte" class="mt-4 grid gap-3 rounded-2xl bg-slate-50 p-4 md:grid-cols-[1fr_1fr_1fr_auto]">
                            <input type="number" min="1" step="1" wire:model="montant" class="champ" placeholder="Montant" autofocus>
                            <select wire:model.live="mode" class="champ">
                                @foreach ($modes as $val => $label) <option value="{{ $val }}">{{ $label }}</option> @endforeach
                            </select>
                            <input type="text" wire:model="reference" class="champ" placeholder="Réf. (MVola, chèque…)" @if ($mode === 'especes') disabled @endif>
                            <div class="flex gap-2">
                                <button type="button" wire:click="$set('acompteSur', null)" class="btn-clair">Annuler</button>
                                <button type="submit" class="btn-camy">Encaisser</button>
                            </div>
                            @error('montant') <p class="text-sm font-semibold text-red-600 md:col-span-4">{{ $message }}</p> @enderror
                        </form>
                    @endif
                </div>
            @empty
                <div class="px-6 py-16 text-center text-slate-400">
                    <x-heroicon-o-bookmark class="mx-auto mb-3 size-10" />
                    Aucune commande. Pour en créer une : préparez le panier dans « Nouvelle vente », puis « Réserver / commande avec acompte ».
                </div>
            @endforelse
        </div>
        <div class="border-t border-slate-100 p-4">{{ $commandes->links() }}</div>
    </div>
</div>
