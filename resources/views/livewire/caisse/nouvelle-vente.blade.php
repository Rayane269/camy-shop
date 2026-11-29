@php
    $qte = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', ' '), '0'), ',');
    $client = $this->client();
    $diff = $this->verse - $this->total;
@endphp

<div data-douchette="scanner"
     x-data
     x-init="$nextTick(() => $refs.recherche?.focus())"
     @keydown.f9.window.prevent="$wire.valider()"
     @keydown.f2.window.prevent="$refs.recherche.focus()">

    {{-- État pour l'affichage client (2e écran) : lu par resources/js/app.js --}}
    <div id="etat-affichage" class="hidden" data-etat="{{ json_encode($this->etatAffichage()) }}"></div>

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-black uppercase tracking-tight text-slate-900">
            Nouvelle <span class="text-camy-600">vente</span>
        </h1>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="$toggle('panneauListe')" class="btn-clair text-xs uppercase tracking-widest">
                <x-heroicon-o-academic-cap class="size-4" /> Liste scolaire
            </button>
            <span class="inline-flex items-center gap-2 rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-700">
                <span class="size-2 animate-pulse rounded-full bg-emerald-500"></span> Douchette prête
            </span>
        </div>
    </div>

    {{-- Livraison d'une commande client --}}
    @if ($this->commande)
        <div class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-or-200 bg-or-50 px-6 py-4">
            <div class="flex items-center gap-3">
                <x-heroicon-o-gift class="size-7 text-or-600" />
                <div>
                    <p class="font-black text-slate-800">Livraison de la commande {{ $this->commande->numero }} — {{ $this->commande->client->nom }}</p>
                    <p class="text-sm text-slate-600">Total {{ number_format((float) $this->commande->total, 0, ',', ' ') }} KMF · acompte versé {{ number_format($this->commande->acompteVerse(), 0, ',', ' ') }} KMF · prix de la réservation conservés</p>
                </div>
            </div>
            <button type="button" wire:click="oublierCommande" class="btn-clair py-1.5 text-xs">Abandonner</button>
        </div>
    @endif

    {{-- Choix d'une liste scolaire --}}
    @if ($panneauListe)
        <div class="carte mb-6 p-6">
            <div class="mb-4 flex items-center justify-between gap-4">
                <h3 class="font-black uppercase tracking-tight text-slate-700">Charger la liste d'une classe</h3>
                <button type="button" wire:click="$set('panneauListe', false)" class="text-slate-400 hover:text-slate-700">&times;</button>
            </div>
            <input type="text" wire:model.live.debounce.250ms="rechercheListe" class="champ" placeholder="École ou classe (ex. Fundi, CM2, 6e)…" autocomplete="off">
            <div class="mt-4 grid gap-2 md:grid-cols-2">
                @forelse ($this->listesTrouvees as $liste)
                    <div wire:key="ls-{{ $liste->id }}" class="flex items-center justify-between gap-3 rounded-xl border border-slate-100 px-4 py-3 hover:border-camy-200 hover:bg-camy-50">
                        <div class="min-w-0">
                            <p class="truncate font-bold text-slate-800">{{ $liste->niveau }} — {{ $liste->ecole }}</p>
                            <p class="text-xs text-slate-500">{{ $liste->annee_scolaire }} · {{ $liste->lignes_count }} ligne(s)</p>
                        </div>
                        <div class="flex shrink-0 gap-1">
                            <button type="button" wire:click="chargerListe({{ $liste->id }})" class="btn-camy py-1.5 text-xs">Ajouter</button>
                            <button type="button" wire:click="chargerListe({{ $liste->id }}, true)" class="btn-clair py-1.5 text-xs" title="Avec les articles facultatifs">+ facult.</button>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">Aucune liste trouvée. Les listes se saisissent au bureau (Écoles et listes).</p>
                @endforelse
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        {{-- ================= COLONNE GAUCHE ================= --}}
        <div class="space-y-6 xl:col-span-2">

            {{-- Recherche / scan --}}
            <div class="carte relative p-4">
                <div class="relative">
                    <x-heroicon-o-qr-code class="pointer-events-none absolute left-4 top-1/2 size-6 -translate-y-1/2 text-camy-500" />
                    <input type="text" x-ref="recherche"
                           wire:model.live.debounce.250ms="recherche"
                           wire:keydown.enter.prevent="scanner"
                           class="champ py-4 pl-14 text-lg"
                           placeholder="Scanner ou rechercher : nom, référence, ISBN, auteur…  [F2]"
                           autocomplete="off">
                </div>

                @if ($this->resultats->isNotEmpty())
                    <div class="absolute inset-x-4 top-full z-30 mt-2 overflow-hidden rounded-2xl border border-slate-100 bg-white shadow-2xl">
                        @foreach ($this->resultats as $p)
                            @php $dispo = (float) ($p->stocks->first()?->quantite ?? 0); @endphp
                            <div wire:key="r-{{ $p->id }}" class="flex items-center gap-2 border-b border-slate-50 pr-3">
                                <button type="button" wire:click="ajouter({{ $p->id }})"
                                        class="flex min-w-0 flex-1 items-center justify-between gap-4 px-5 py-3 text-left transition hover:bg-camy-50 focus:bg-camy-50 focus:outline-none">
                                    <div class="min-w-0">
                                        <p class="truncate font-bold text-slate-800">{{ $p->nom }}</p>
                                        <p class="truncate text-xs font-semibold text-slate-400">
                                            {{ $p->reference }}@if ($p->sous_titre) · {{ $p->sous_titre }}@endif · stock :
                                            <span @class(['text-red-600' => $dispo <= 0, 'text-emerald-600' => $dispo > 0])>{{ $qte($dispo) }}</span>
                                        </p>
                                    </div>
                                    <x-caisse.kmf :montant="$client->prixPour($p)" class="shrink-0 font-black text-camy-700" />
                                </button>
                                @foreach ($p->conditionnements as $cond)
                                    <button type="button" wire:click="ajouter({{ $p->id }}, {{ $cond->id }})" wire:key="r-{{ $p->id }}-{{ $cond->id }}"
                                            class="shrink-0 rounded-lg bg-slate-100 px-2.5 py-1.5 text-left text-[11px] font-black text-slate-600 hover:bg-camy-100 hover:text-camy-700"
                                            title="{{ $cond->nom }} ({{ $qte($cond->quantite) }} unités)">
                                        {{ $cond->nom }}<br><x-caisse.kmf :montant="$client->prixPour($p, 1, $cond)" class="text-camy-700" />
                                    </button>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Client --}}
            <div class="carte overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-gradient-to-r from-white via-camy-50/50 to-white px-6 py-4">
                    <div class="flex items-center gap-2">
                        <x-heroicon-o-user class="size-5 text-camy-600" />
                        <h3 class="font-black uppercase tracking-tight text-slate-700">Client</h3>
                    </div>
                    <div class="flex rounded-full bg-slate-100 p-1">
                        <button type="button" wire:click="choisirModeClient('comptoir')"
                                @class(['rounded-full px-4 py-1.5 text-xs font-black uppercase tracking-wider transition', 'bg-white text-camy-700 shadow' => $modeClient === 'comptoir', 'text-slate-500' => $modeClient !== 'comptoir'])>
                            Comptoir
                        </button>
                        <button type="button" wire:click="choisirModeClient('fidele')"
                                @class(['rounded-full px-4 py-1.5 text-xs font-black uppercase tracking-wider transition', 'bg-white text-camy-700 shadow' => $modeClient === 'fidele', 'text-slate-500' => $modeClient !== 'fidele'])>
                            Client fidèle
                        </button>
                    </div>
                </div>

                <div class="p-6">
                    @if ($modeClient === 'comptoir')
                        <p class="text-sm text-slate-500">Vente sans coordonnées client. Passez en « Client fidèle » pour le prix gros (écoles, revendeurs), le crédit ou les acomptes.</p>
                    @elseif ($clientId)
                        <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-camy-50 p-4 ring-1 ring-camy-100">
                            <div class="flex items-center gap-3">
                                <span class="flex size-11 items-center justify-center rounded-full bg-gradient-to-br from-camy-400 to-camy-600 font-black text-white">{{ mb_strtoupper(mb_substr($client->nom, 0, 1)) }}</span>
                                <div>
                                    <p class="font-black text-slate-800">{{ $client->nom }}</p>
                                    <p class="text-sm text-slate-500">{{ $client->telephone ?? 'Pas de téléphone' }} · {{ $client->type->label() }}</p>
                                    @if ($this->soldeAcompte > 0)
                                        <p class="mt-1 inline-flex items-center gap-1 rounded-full bg-or-100 px-2 py-0.5 text-xs font-black text-or-700">
                                            <x-heroicon-o-banknotes class="size-3.5" /> Acompte / avoir : {{ number_format($this->soldeAcompte, 0, ',', ' ') }} KMF
                                        </p>
                                    @endif
                                </div>
                            </div>
                            <div class="text-right text-xs font-semibold text-slate-500">
                                @if ($client->aTarifGros())
                                    <span class="badge bg-camy-600 text-white">Prix gros</span><br>
                                @endif
                                @if ((float) $client->plafond_credit > 0)
                                    Crédit : <x-caisse.kmf :montant="$client->encoursCredit()" /> dû / <x-caisse.kmf :montant="$client->plafond_credit" />
                                @endif
                            </div>
                            <button type="button" wire:click="oublierClient" class="btn-clair py-1.5 text-xs">Changer</button>
                        </div>
                    @else
                        <input type="text" wire:model.live.debounce.300ms="rechercheClient" class="champ" placeholder="Téléphone ou nom du client…" autocomplete="off">
                        @if ($this->clientsTrouves->isNotEmpty())
                            <div class="mt-3 space-y-2">
                                @foreach ($this->clientsTrouves as $c)
                                    <button type="button" wire:click="choisirClient({{ $c->id }})" wire:key="c-{{ $c->id }}"
                                            class="flex w-full items-center justify-between rounded-xl border border-slate-100 px-4 py-3 text-left hover:border-camy-200 hover:bg-camy-50">
                                        <span class="font-bold">{{ $c->nom }}</span>
                                        <span class="text-sm text-slate-500">{{ $c->telephone }}</span>
                                    </button>
                                @endforeach
                            </div>
                        @elseif (mb_strlen(trim($rechercheClient)) >= 2)
                            <div class="mt-4 rounded-2xl border border-dashed border-camy-200 bg-camy-50/40 p-4">
                                <p class="mb-3 text-sm font-semibold text-slate-600">Aucun client trouvé. Le créer maintenant :</p>
                                <div class="grid gap-3 sm:grid-cols-[1fr_auto_auto]">
                                    <input type="text" wire:model="nouveauClientNom" class="champ" placeholder="Nom du client" wire:keydown.enter.prevent="creerClient">
                                    <select wire:model="nouveauClientType" class="champ">
                                        @foreach (\App\Enums\TypeClient::options() as $val => $label)
                                            <option value="{{ $val }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <button type="button" wire:click="creerClient" class="btn-sombre">Créer</button>
                                </div>
                                @error('nouveauClientNom') <p class="mt-2 text-sm font-semibold text-red-600">{{ $message }}</p> @enderror
                            </div>
                        @endif
                    @endif
                </div>
            </div>

            {{-- Panier --}}
            <div class="carte overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-100 bg-slate-50 px-6 py-4">
                    <div class="flex items-center gap-2">
                        <x-heroicon-o-shopping-cart class="size-5 text-camy-600" />
                        <h3 class="font-black uppercase tracking-tight text-slate-700">Panier</h3>
                    </div>
                    @if (count($panier))
                        <button type="button" wire:click="reinitialiser" wire:confirm="Vider le panier ?" class="text-xs font-black uppercase tracking-widest text-slate-400 hover:text-red-600">Vider</button>
                    @endif
                </div>

                @forelse ($panier as $id => $ligne)
                    @php $unites = (float) $ligne['quantite'] * (float) ($ligne['facteur'] ?? 1); @endphp
                    <div wire:key="l-{{ $id }}" class="grid grid-cols-[1fr_auto] items-center gap-4 border-b border-slate-50 px-6 py-4 sm:grid-cols-[1fr_auto_auto_auto]">
                        <div class="min-w-0">
                            <p class="truncate font-bold text-slate-800">{{ $ligne['nom'] }}</p>
                            @if (! empty($ligne['sous_titre']))
                                <p class="truncate text-xs text-slate-500">{{ $ligne['sous_titre'] }}</p>
                            @endif
                            <p class="text-xs font-semibold text-slate-400">
                                {{ $ligne['reference'] }} ·
                                @if (auth()->user()->estAdmin())
                                    <input type="number" min="0" step="1" wire:model.live.debounce.500ms="panier.{{ $id }}.prix"
                                           class="w-28 rounded-lg border border-slate-200 px-2 py-0.5 text-right text-xs font-bold text-slate-700"> KMF / {{ mb_strtolower($ligne['unite']) }}
                                @else
                                    <x-caisse.kmf :montant="$ligne['prix']" /> / {{ mb_strtolower($ligne['unite']) }}
                                @endif
                                @if ((float) $ligne['prix'] < (float) ($ligne['prix_detail'] ?? $ligne['prix']) - 0.009)
                                    <span class="ml-1 rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-black uppercase text-emerald-700">Prix gros</span>
                                @endif
                            </p>
                            @if ($unites > (float) $ligne['stock'])
                                <p class="mt-1 text-xs font-bold text-amber-600">⚠ Stock disponible : {{ $qte($ligne['stock']) }} unité(s)</p>
                            @endif
                        </div>

                        <div class="flex items-center gap-1">
                            <button type="button" wire:click="changerQuantite('{{ $id }}', -1)" class="flex size-9 items-center justify-center rounded-lg border border-slate-200 font-black text-slate-600 hover:bg-slate-50">−</button>
                            <input type="number" min="0" step="{{ $ligne['decimale'] ? '0.5' : '1' }}"
                                   wire:model.live.debounce.500ms="panier.{{ $id }}.quantite"
                                   class="w-20 rounded-lg border border-slate-200 py-1.5 text-center font-black tabular-nums">
                            <button type="button" wire:click="changerQuantite('{{ $id }}', 1)" class="flex size-9 items-center justify-center rounded-lg border border-slate-200 font-black text-slate-600 hover:bg-slate-50">+</button>
                        </div>

                        <x-caisse.kmf :montant="round((float) $ligne['quantite'] * (float) $ligne['prix'])" class="hidden min-w-28 text-right text-lg font-black text-slate-900 sm:block" />

                        <button type="button" wire:click="retirer('{{ $id }}')" class="hidden text-slate-300 hover:text-red-600 sm:block" title="Retirer">
                            <x-heroicon-o-trash class="size-5" />
                        </button>
                    </div>
                @empty
                    <div class="flex flex-col items-center justify-center px-6 py-16 text-center">
                        <div class="mb-4 flex size-16 items-center justify-center rounded-full border border-dashed border-slate-200 bg-slate-50 text-slate-300">
                            <x-heroicon-o-qr-code class="size-8" />
                        </div>
                        @if ($derniereVente)
                            <p class="font-black text-emerald-600">Vente {{ $derniereVente['numero'] }} enregistrée</p>
                            @if ($derniereVente['rendu'] > 0)
                                <p class="mt-1 text-2xl font-black text-slate-900">Monnaie à rendre : <x-caisse.kmf :montant="$derniereVente['rendu']" /></p>
                            @endif
                            <button type="button" wire:click="reimprimer" class="btn-clair mt-4"><x-heroicon-o-printer class="size-4" /> Réimprimer le ticket</button>
                        @else
                            <p class="font-medium text-slate-400">Scannez un article (ou un paquet / carton) pour commencer la vente.</p>
                        @endif
                    </div>
                @endforelse
            </div>
        </div>

        {{-- ================= COLONNE DROITE : RÉSUMÉ CAISSE ================= --}}
        <div>
            <div class="carte sticky top-24 space-y-6 p-6">
                <h3 class="border-b border-slate-100 pb-4 text-sm font-black uppercase tracking-widest text-slate-800">Résumé caisse</h3>

                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="font-medium text-slate-500">Articles</span>
                        <span class="rounded-full bg-camy-50 px-3 py-1 text-sm font-black text-camy-700">{{ $qte(array_sum(array_map(fn ($l) => (float) $l['quantite'], $panier))) }}</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="font-medium text-slate-500">Sous-total</span>
                        <x-caisse.kmf :montant="$this->sousTotal" class="font-bold" />
                    </div>
                    <div class="space-y-2">
                        <div class="flex items-center justify-between gap-4">
                            <span class="font-medium text-slate-500">Remise @if ((float) $remise > 0) <span class="font-black text-or-600">{{ rtrim(rtrim(number_format((float) $remise, 2, ',', ''), '0'), ',') }} %</span> @endif</span>
                            @if ((float) $remise > 0)
                                <span class="font-bold text-or-600">−<x-caisse.kmf :montant="$this->montantRemise()" /></span>
                            @endif
                        </div>
                        <div class="grid grid-cols-7 gap-1">
                            <button type="button" wire:click="choisirRemise(0)"
                                    @class(['rounded-lg py-1.5 text-[11px] font-black transition', 'bg-camy-700 text-white' => (float) $remise == 0, 'bg-slate-100 text-slate-500 hover:bg-slate-200' => (float) $remise != 0])>0</button>
                            @foreach ($this->remisesProposees() as $r)
                                <button type="button" wire:click="choisirRemise({{ $r['pct'] }})" @disabled(! $r['permis'])
                                        title="{{ $r['permis'] ? 'Remise de '.$r['pct'].' %' : 'Au-delà de votre plafond : demandez au gérant' }}"
                                        @class(['rounded-lg py-1.5 text-[11px] font-black transition disabled:cursor-not-allowed disabled:opacity-30',
                                            'bg-or-500 text-white' => (float) $remise == $r['pct'],
                                            'bg-or-50 text-or-700 hover:bg-or-100' => (float) $remise != $r['pct']])>{{ rtrim(rtrim(number_format($r['pct'], 2, ',', ''), '0'), ',') }}%</button>
                            @endforeach
                        </div>
                    </div>
                    <div class="border-t border-dashed border-slate-200 pt-4">
                        <p class="etiquette text-right">Montant total</p>
                        <p class="chiffre text-right text-5xl text-slate-900"><x-caisse.kmf :montant="$this->total" /></p>
                    </div>
                </div>

                {{-- Paiements --}}
                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <p class="etiquette">Paiement</p>
                        <div class="flex gap-1">
                            <button type="button" wire:click="ajouterPaiement('mvola')" class="rounded-lg bg-amber-50 px-2 py-1 text-[10px] font-black uppercase text-amber-700 hover:bg-amber-100">+ MVola</button>
                            <button type="button" wire:click="ajouterPaiement('huri_money')" class="rounded-lg bg-amber-50 px-2 py-1 text-[10px] font-black uppercase text-amber-700 hover:bg-amber-100">+ Huri</button>
                            <button type="button" wire:click="ajouterPaiement('carte')" class="rounded-lg bg-camy-50 px-2 py-1 text-[10px] font-black uppercase text-camy-700 hover:bg-camy-100">+ Carte</button>
                            @if ($this->soldeAcompte > 0)
                                <button type="button" wire:click="utiliserAcompte" class="rounded-lg bg-or-100 px-2 py-1 text-[10px] font-black uppercase text-or-700 hover:bg-or-200">+ Acompte</button>
                            @endif
                        </div>
                    </div>

                    @foreach ($paiements as $i => $p)
                        <div wire:key="p-{{ $i }}" class="space-y-2 rounded-2xl bg-slate-50 p-3">
                            <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] items-center gap-2">
                                <select wire:model.live="paiements.{{ $i }}.mode" class="min-w-0 rounded-lg border border-slate-200 bg-white px-2 py-2 text-sm font-bold">
                                    @foreach ($modes as $val => $label)
                                        <option value="{{ $val }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                <input type="number" min="0" step="1" placeholder="Montant"
                                       wire:model.live.debounce.300ms="paiements.{{ $i }}.montant"
                                       class="min-w-0 rounded-lg border border-slate-200 bg-white px-3 py-2 text-right font-black tabular-nums">
                                <button type="button" wire:click="retirerPaiement({{ $i }})" class="px-1 text-slate-300 hover:text-red-600">&times;</button>
                            </div>
                            @if ($p['mode'] !== 'especes')
                                <input type="text" wire:model="paiements.{{ $i }}.reference" placeholder="N° de transaction / référence"
                                       class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
                            @endif
                        </div>
                    @endforeach

                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" wire:click="montantExact" class="rounded-lg bg-camy-600 px-3 py-1.5 text-xs font-black text-white">Montant exact</button>
                        @foreach ([1000, 2000, 5000, 10000] as $billet)
                            <button type="button" wire:click="ajouterBillet({{ $billet }})" class="rounded-lg bg-emerald-50 px-2.5 py-1.5 text-xs font-black text-emerald-700 hover:bg-emerald-100">+{{ number_format($billet, 0, ',', ' ') }}</button>
                        @endforeach
                    </div>

                    <div class="space-y-1 rounded-2xl border border-slate-100 p-3">
                        <div class="flex justify-between text-sm"><span class="text-slate-500">Versé</span><x-caisse.kmf :montant="$this->verse" class="font-bold" /></div>
                        @if ($diff > 0)
                            <div class="flex items-center justify-between"><span class="font-bold text-emerald-700">Monnaie à rendre</span><x-caisse.kmf :montant="$diff" class="text-2xl font-black text-emerald-600" /></div>
                        @elseif ($diff < 0 && $this->total > 0)
                            <div class="flex items-center justify-between"><span class="font-bold text-red-700">Reste à payer</span><x-caisse.kmf :montant="-$diff" class="text-2xl font-black text-red-600" /></div>
                            @if ($this->verse > 0 || $clientId)
                                <p class="text-xs text-slate-500">Le reste sera enregistré en crédit client.</p>
                            @endif
                        @endif
                    </div>

                    <input type="text" wire:model="notes" placeholder="Note (optionnel)" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                </div>

                <button type="button" wire:click="valider" wire:loading.attr="disabled" wire:target="valider" @disabled(empty($panier))
                        class="btn-camy w-full py-5 text-lg uppercase tracking-widest">
                    <x-heroicon-o-check-circle class="size-6" />
                    <span wire:loading.remove wire:target="valider">Valider [F9]</span>
                    <span wire:loading wire:target="valider">Enregistrement…</span>
                </button>

                @unless ($this->commande)
                    <div class="border-t border-slate-100 pt-4">
                        @if ($panneauCommande)
                            <div class="space-y-3 rounded-2xl bg-or-50 p-4 ring-1 ring-or-200">
                                <p class="text-sm font-semibold text-slate-700">Rien ne sort du stock : le montant saisi ci-dessus est encaissé comme <b>acompte</b>. Le client est prévenu quand c'est prêt.</p>
                                <label class="block text-xs font-bold text-slate-500">Date prévue (arrivée des livres…)
                                    <input type="date" wire:model="datePrevue" class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm">
                                </label>
                                <div class="flex gap-2">
                                    <button type="button" wire:click="$set('panneauCommande', false)" class="btn-clair flex-1 text-xs">Annuler</button>
                                    <button type="button" wire:click="enregistrerCommande" wire:loading.attr="disabled" class="btn-sombre flex-1 text-xs">Enregistrer la commande</button>
                                </div>
                            </div>
                        @else
                            <button type="button" wire:click="$set('panneauCommande', true)" @disabled(empty($panier))
                                    class="btn-clair w-full text-xs uppercase tracking-widest">
                                <x-heroicon-o-bookmark class="size-4" /> Réserver / commande avec acompte
                            </button>
                        @endif
                    </div>
                @endunless

                @if ($derniereDetection)
                    <div class="border-t border-slate-100 pt-5">
                        <p class="etiquette mb-3 text-camy-500">Dernière détection</p>
                        <div class="flex items-center justify-between gap-3 rounded-xl border border-slate-100 bg-slate-50 p-3">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-bold text-slate-800">{{ $derniereDetection['nom'] }}</p>
                                <span class="mt-1 inline-block rounded bg-or px-2 py-0.5 text-[10px] font-black uppercase">Scan OK</span>
                            </div>
                            <x-caisse.kmf :montant="$derniereDetection['prix']" class="font-black text-camy-700" />
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
