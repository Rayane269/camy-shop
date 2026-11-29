@php
    $qte = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', ' '), '0'), ',');
    $retournable = $vente->lignes->contains(fn ($l) => $l->quantiteRetournable() > 0);
@endphp
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <a href="{{ route('caisse.ventes') }}" wire:navigate class="text-xs font-black uppercase tracking-widest text-slate-400 hover:text-camy-600">← Mes ventes</a>
            <h1 class="mt-1 flex items-center gap-3 text-2xl font-black uppercase tracking-tight text-slate-900">
                Vente <span class="text-camy-600">{{ $vente->numero }}</span> <x-caisse.statut-vente :vente="$vente" />
            </h1>
            <p class="text-sm font-semibold text-slate-400">{{ $vente->created_at->format('d/m/Y à H:i') }} · {{ $vente->user->name }} · {{ $vente->client->nom }}</p>
        </div>
        <div class="flex gap-2">
            <button type="button" wire:click="reimprimer" class="btn-clair"><x-heroicon-o-printer class="size-4" /> Réimprimer</button>
            @if ($vente->resteDu() <= 0 && ($lien = app(\App\Services\MessageService::class)->url('merci', $vente)))
                <a href="{{ $lien }}" target="_blank" class="btn-clair text-emerald-700"><x-heroicon-o-chat-bubble-left-right class="size-4" /> Remercier</a>
            @endif
            @if ($retournable)
                <button type="button" wire:click="$toggle('modeRetour')" class="btn-danger"><x-heroicon-o-arrow-uturn-left class="size-4" /> Retour client</button>
            @endif
        </div>
    </div>

    {{-- ================= RETOUR ================= --}}
    @if ($modeRetour && $retournable)
        <form wire:submit="retourner" class="carte space-y-5 border-red-200 p-6 ring-2 ring-red-100">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-black uppercase tracking-tight text-red-700">Retour d'articles</h2>
                <button type="button" wire:click="toutRetourner" class="text-xs font-black uppercase tracking-widest text-red-600 hover:underline">Tout retourner</button>
            </div>
            <div class="divide-y divide-slate-100 rounded-2xl border border-slate-100">
                @foreach ($vente->lignes as $l)
                    @if ($l->quantiteRetournable() > 0)
                        <div class="flex items-center justify-between gap-4 px-4 py-3" wire:key="r-{{ $l->id }}">
                            <div>
                                <p class="font-bold">{{ $l->designation }}</p>
                                <p class="text-xs text-slate-500">Retournable : {{ $qte($l->quantiteRetournable()) }} × <x-caisse.kmf :montant="$l->prix_unitaire" /></p>
                            </div>
                            <input type="number" min="0" max="{{ $l->quantiteRetournable() }}" step="any"
                                   wire:model="quantitesRetour.{{ $l->id }}" class="w-24 rounded-lg border border-slate-200 py-2 text-center font-black">
                        </div>
                    @endif
                @endforeach
            </div>
            <div class="grid gap-4 md:grid-cols-3">
                <label class="block md:col-span-2">
                    <span class="etiquette">Motif</span>
                    <input type="text" wire:model="motif" class="champ mt-2" placeholder="Mauvais niveau / mauvaise édition, livre abîmé, erreur…">
                    @error('motif') <span class="mt-1 block text-sm font-semibold text-red-600">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="etiquette">Remboursement</span>
                    <select wire:model="modeRemboursement" class="champ mt-2">
                        @foreach ($modes as $val => $label) <option value="{{ $val }}">{{ $label }}</option> @endforeach
                    </select>
                </label>
            </div>
            <label class="flex items-center gap-2 text-sm font-semibold text-slate-600">
                <input type="checkbox" wire:model="remettreEnStock" class="size-4 rounded border-slate-300 text-camy-600">
                Remettre les articles en stock (décocher si défectueux)
            </label>
            <div class="flex justify-end gap-2">
                <button type="button" wire:click="$set('modeRetour', false)" class="btn-clair">Annuler</button>
                <button type="submit" class="btn-danger">Valider le retour</button>
            </div>
        </form>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="carte overflow-hidden">
                <div class="border-b border-slate-100 px-6 py-4"><h2 class="font-black uppercase tracking-tight">Articles</h2></div>
                <table class="min-w-full text-sm">
                    <thead><tr class="bg-slate-50/60 text-left">
                        <th class="etiquette px-6 py-3">Article</th><th class="etiquette px-6 py-3 text-right">Qté</th>
                        <th class="etiquette px-6 py-3 text-right">Prix unit.</th><th class="etiquette px-6 py-3 text-right">Total</th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-50">
                        @foreach ($vente->lignes as $l)
                            <tr>
                                <td class="px-6 py-3 font-semibold">{{ $l->designation }}
                                    @if ((float) $l->quantite_retournee > 0) <span class="badge ml-2 bg-amber-50 text-amber-700">{{ $qte($l->quantite_retournee) }} retourné(s)</span> @endif
                                </td>
                                <td class="px-6 py-3 text-right font-bold tabular-nums">{{ $qte($l->quantite) }}</td>
                                <td class="px-6 py-3 text-right"><x-caisse.kmf :montant="$l->prix_unitaire" /></td>
                                <td class="px-6 py-3 text-right"><x-caisse.kmf :montant="$l->total" class="font-black" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="carte overflow-hidden">
                <div class="border-b border-slate-100 px-6 py-4"><h2 class="font-black uppercase tracking-tight">Paiements</h2></div>
                @forelse ($vente->paiements as $p)
                    <div class="flex items-center justify-between border-b border-slate-50 px-6 py-3 text-sm">
                        <div><span class="badge bg-camy-50 text-camy-700">{{ $p->mode->label() }}</span>
                            <span class="ml-2 text-slate-500">{{ $p->created_at->format('d/m/Y H:i') }} @if ($p->reference) · Réf. {{ $p->reference }} @endif</span></div>
                        <x-caisse.kmf :montant="$p->montant" class="font-black" />
                    </div>
                @empty
                    <p class="px-6 py-6 text-sm text-slate-400">Aucun paiement.</p>
                @endforelse
            </div>

            @if ($vente->retours->isNotEmpty())
                <div class="carte overflow-hidden">
                    <div class="border-b border-slate-100 px-6 py-4"><h2 class="font-black uppercase tracking-tight">Retours</h2></div>
                    @foreach ($vente->retours as $r)
                        <div class="flex items-center justify-between border-b border-slate-50 px-6 py-3 text-sm">
                            <div><span class="font-black">{{ $r->numero }}</span> <span class="text-slate-500">· {{ $r->created_at->format('d/m/Y H:i') }} · {{ $r->motif }}</span></div>
                            <div class="text-right">−<x-caisse.kmf :montant="$r->total" class="font-black" />
                                @if ((float) $r->montant_rembourse > 0)<p class="text-xs text-slate-500">remboursé <x-caisse.kmf :montant="$r->montant_rembourse" /></p>@endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="space-y-6">
            <div class="carte space-y-3 p-6">
                @if ((float) $vente->remise > 0)
                    <div class="flex justify-between text-sm"><span class="text-slate-500">Sous-total</span><x-caisse.kmf :montant="$vente->sous_total" /></div>
                    <div class="flex justify-between text-sm"><span class="text-slate-500">Remise{{ $vente->remise_pourcentage ? " ".$qte($vente->remise_pourcentage)." %" : "" }}</span><span>−<x-caisse.kmf :montant="$vente->remise" /></span></div>
                @endif
                <div class="flex items-end justify-between"><span class="etiquette">Total</span><x-caisse.kmf :montant="$vente->total" class="text-3xl font-black" /></div>
                @if ((float) $vente->total_retourne > 0)
                    <div class="flex justify-between text-sm"><span class="text-slate-500">Retours</span><span>−<x-caisse.kmf :montant="$vente->total_retourne" /></span></div>
                @endif
                <div class="flex justify-between text-sm"><span class="text-slate-500">Payé</span><x-caisse.kmf :montant="$vente->montant_paye" /></div>
                @if ((float) $vente->montant_rembourse > 0)
                    <div class="flex justify-between text-sm"><span class="text-slate-500">Remboursé</span><x-caisse.kmf :montant="$vente->montant_rembourse" /></div>
                @endif
                @if ($vente->resteDu() > 0)
                    <div class="flex items-end justify-between border-t border-dashed pt-3"><span class="font-black text-red-700">Reste dû</span><x-caisse.kmf :montant="$vente->resteDu()" class="text-2xl font-black text-red-600" /></div>
                @endif
            </div>

            @if ($vente->resteDu() > 0)
                <form wire:submit="encaisser" class="carte space-y-4 p-6">
                    <h3 class="font-black uppercase tracking-tight">Encaisser le reste</h3>
                    @if (! $this->session)
                        <p class="rounded-xl bg-amber-50 p-3 text-sm font-semibold text-amber-700">Ouvrez votre caisse pour encaisser.</p>
                    @endif
                    <select wire:model.live="modeEncaissement" class="champ">
                        @foreach ($modes as $val => $label) <option value="{{ $val }}">{{ $label }}</option> @endforeach
                    </select>
                    <input type="number" min="1" wire:model="montantEncaisse" class="champ text-right text-xl font-black" placeholder="Montant">
                    @error('montantEncaisse') <span class="block text-sm font-semibold text-red-600">{{ $message }}</span> @enderror
                    @if ($modeEncaissement !== 'especes')
                        <input type="text" wire:model="referenceEncaissement" class="champ" placeholder="Référence de transaction">
                    @endif
                    <button type="submit" class="btn-camy w-full" @disabled(! $this->session)><x-heroicon-o-banknotes class="size-5" /> Encaisser</button>
                </form>
            @endif

            @if ($vente->notes)
                <div class="carte p-6"><p class="etiquette mb-2">Note</p><p class="text-sm">{{ $vente->notes }}</p></div>
            @endif
        </div>
    </div>
</div>
