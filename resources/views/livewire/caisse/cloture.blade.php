<div class="mx-auto max-w-5xl space-y-6">
    <h1 class="text-2xl font-black uppercase tracking-tight text-slate-900">Clôture de <span class="text-camy-600">caisse</span></h1>

    @if ($this->sessionCloturee)
        @php $s = $this->sessionCloturee; $ecart = (float) $s->ecart; @endphp
        <div class="carte space-y-6 p-8 text-center">
            <span class="mx-auto flex size-16 items-center justify-center rounded-full bg-emerald-50 text-emerald-600"><x-heroicon-o-check-badge class="size-9" /></span>
            <div>
                <h2 class="text-2xl font-black uppercase tracking-tight">Caisse clôturée</h2>
                <p class="text-slate-500">Session n° {{ $s->id }} · {{ $s->ouverte_le->format('d/m H:i') }} → {{ $s->fermee_le->format('H:i') }}</p>
            </div>
            <div class="mx-auto grid max-w-2xl grid-cols-3 gap-4">
                <div class="rounded-2xl bg-slate-50 p-4"><p class="etiquette">Attendu</p><x-caisse.kmf :montant="$s->especes_attendues" class="mt-1 block text-xl font-black" /></div>
                <div class="rounded-2xl bg-slate-50 p-4"><p class="etiquette">Compté</p><x-caisse.kmf :montant="$s->especes_comptees" class="mt-1 block text-xl font-black" /></div>
                <div @class(['rounded-2xl p-4', 'bg-red-50 text-red-700' => $ecart < 0, 'bg-emerald-50 text-emerald-700' => $ecart >= 0])>
                    <p class="etiquette">Écart</p><p class="mt-1 text-xl font-black tabular-nums">{{ $ecart > 0 ? '+' : '' }}{{ number_format($ecart, 0, ',', ' ') }} KMF</p>
                </div>
            </div>
            <div class="flex flex-wrap justify-center gap-3">
                <a href="{{ route('caisse.rapport', $s) }}" target="_blank" class="btn-camy"><x-heroicon-o-printer class="size-5" /> Imprimer le rapport</a>
                <a href="{{ route('caisse.accueil') }}" wire:navigate class="btn-clair">Retour à l'accueil</a>
            </div>
        </div>
    @elseif (! $this->session)
        <div class="carte p-10 text-center">
            <p class="text-slate-500">Aucune caisse ouverte.</p>
            <a href="{{ route('caisse.accueil') }}" wire:navigate class="btn-camy mt-4">Ouvrir la caisse</a>
        </div>
    @else
        <div class="grid gap-6 lg:grid-cols-2">
            {{-- Résumé --}}
            <div class="carte space-y-5 p-6">
                <h2 class="font-black uppercase tracking-tight">Ma journée</h2>
                <p class="text-sm text-slate-500">Ouverte le {{ $this->session->ouverte_le->format('d/m/Y à H:i') }} · {{ $this->session->ventes()->count() }} vente(s)</p>
                <div class="divide-y divide-slate-100 rounded-2xl border border-slate-100">
                    @forelse ($modes as $m)
                        @php $net = ($parMode[$m->value] ?? 0) - ($rembourse[$m->value] ?? 0); @endphp
                        @if (isset($parMode[$m->value]) || isset($rembourse[$m->value]))
                            <div class="flex justify-between px-4 py-3"><span class="font-semibold">{{ $m->label() }}</span><x-caisse.kmf :montant="$net" class="font-black" /></div>
                        @endif
                    @empty
                    @endforelse
                    @if (empty($parMode)) <p class="px-4 py-3 text-sm text-slate-400">Aucun encaissement.</p> @endif
                </div>
                {{-- Sorties de caisse (petites dépenses payées avec le tiroir) --}}
                <div class="rounded-2xl border border-slate-100" x-data="{ ouvert: false }">
                    <div class="flex items-center justify-between px-4 py-3">
                        <span class="font-semibold">Sorties de caisse</span>
                        <div class="flex items-center gap-3">
                            @if ($sorties->isNotEmpty()) <x-caisse.kmf :montant="$sorties->sum('montant')" class="font-black text-red-600" /> @endif
                            <button type="button" x-on:click="ouvert = !ouvert" class="btn-clair px-3 py-1.5 text-xs"><x-heroicon-o-minus-circle class="size-4" /> Sortie</button>
                        </div>
                    </div>
                    @foreach ($sorties as $s)
                        <div class="flex justify-between border-t border-slate-100 px-4 py-2 text-sm" wire:key="sortie-{{ $s->id }}">
                            <span class="text-slate-600">{{ $s->libelle }} <span class="text-xs text-slate-400">· {{ $s->categorie->getLabel() }}</span></span>
                            <span class="font-bold tabular-nums text-red-600">{{ number_format((float) $s->montant, 0, ',', ' ') }}</span>
                        </div>
                    @endforeach
                    <form x-show="ouvert" x-cloak wire:submit="ajouterSortie" x-on:sortie-ajoutee.window="ouvert = false" class="space-y-3 border-t border-slate-100 bg-slate-50 p-4">
                        <p class="text-xs text-slate-500">Argent pris dans le tiroir pour une petite dépense (taxi, carburant, fournitures…). Gardez le reçu.</p>
                        <div class="grid grid-cols-2 gap-2">
                            <select wire:model="sortieCategorie" class="champ">
                                @foreach (\App\Enums\CategorieOperation::sortiesDeCaisse() as $v => $l) <option value="{{ $v }}">{{ $l }}</option> @endforeach
                            </select>
                            <input type="number" inputmode="numeric" min="1" wire:model="sortieMontant" class="champ text-right" placeholder="Montant">
                        </div>
                        <input type="text" wire:model="sortieLibelle" class="champ" placeholder="Motif : taxi livraison Mitsamiouli…" maxlength="150">
                        @error('sortieMontant') <p class="text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
                        @error('sortieLibelle') <p class="text-xs font-semibold text-red-600">{{ $message }}</p> @enderror
                        <button type="submit" class="btn-camy w-full py-2.5 text-sm">Enregistrer la sortie</button>
                    </form>
                </div>

                <div class="rounded-2xl bg-gradient-to-br from-camy-500 to-camy-900 p-5 text-white">
                    <p class="etiquette text-camy-200">Espèces attendues dans le tiroir</p>
                    <x-caisse.kmf :montant="$attendues" class="mt-1 block text-4xl font-black" />
                    <p class="mt-1 text-xs text-camy-100">fond de caisse {{ number_format((float) $this->session->fond_initial, 0, ',', ' ') }} KMF compris</p>
                </div>
                <a href="{{ route('caisse.rapport', $this->session) }}" target="_blank" class="btn-clair w-full"><x-heroicon-o-document-text class="size-4" /> Voir le rapport provisoire</a>
            </div>

            {{-- Comptage --}}
            <form wire:submit="cloturer" class="carte space-y-5 p-6">
                <h2 class="font-black uppercase tracking-tight">Compter les espèces</h2>
                <div class="grid grid-cols-2 gap-2">
                    @foreach ($billets as $valeur => $nombre)
                        <label class="flex items-center gap-2 rounded-xl bg-slate-50 px-3 py-2">
                            <span class="w-16 shrink-0 whitespace-nowrap text-right text-sm font-black tabular-nums text-slate-600">{{ number_format($valeur, 0, ',', ' ') }}</span>
                            <span class="text-slate-400">×</span>
                            <input type="number" min="0" wire:model.live.debounce.400ms="billets.{{ $valeur }}" class="w-full rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-center font-bold">
                        </label>
                    @endforeach
                </div>
                <label class="block">
                    <span class="etiquette">Total espèces comptées (KMF)</span>
                    <input type="number" min="0" wire:model.live.debounce.400ms="especesComptees" class="champ mt-2 text-3xl font-black">
                    @error('especesComptees') <span class="mt-1 block text-sm font-semibold text-red-600">{{ $message }}</span> @enderror
                </label>
                @if ($especesComptees !== '' && $especesComptees !== null)
                    @php $e = (float) $especesComptees - $attendues; @endphp
                    <p @class(['rounded-xl p-3 text-center font-black', 'bg-red-50 text-red-700' => $e < 0, 'bg-emerald-50 text-emerald-700' => $e > 0, 'bg-slate-50 text-slate-600' => $e == 0])>
                        Écart : {{ $e > 0 ? '+' : '' }}{{ number_format($e, 0, ',', ' ') }} KMF
                    </p>
                @endif
                <textarea wire:model="notes" rows="2" class="champ" placeholder="Remarques (optionnel)"></textarea>
                <button type="submit" class="btn-danger w-full py-4 uppercase tracking-widest" wire:confirm="Clôturer définitivement la caisse ?">
                    <x-heroicon-o-lock-closed class="size-5" /> Clôturer ma caisse
                </button>
            </form>
        </div>
    @endif
</div>
