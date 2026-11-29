<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Librairie Camy — Bienvenue</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
{{--
    Affichage client : à ouvrir sur le 2e écran (bouton « écran » dans la barre de la caisse),
    puis F11 pour le plein écran. Reçoit le panier en direct depuis l'onglet de vente (BroadcastChannel).
--}}
<body class="h-screen overflow-hidden bg-camy-950 font-sans text-white"
      x-data="{
          etat: { statut: 'accueil' },
          kmf(v) { return new Intl.NumberFormat('fr-FR').format(Math.round(v || 0)).replace(/[\u202f\u00a0]/g, ' ') + ' KMF' },
          qte(v) { return new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 3 }).format(v).replace(/[\u202f\u00a0]/g, ' ') },
          init() { const go = () => window.CamyCaisse ? window.CamyCaisse.ecouterAffichage(e => this.etat = e) : setTimeout(go, 50); go(); },
      }">

    {{-- Bandeau --}}
    <header class="flex items-center justify-between bg-white px-10 py-5">
        <span class="flex items-center gap-4">
            <img src="{{ asset('images/logo-icone.png') }}" alt="Librairie Camy" class="h-14">
            <span class="text-3xl font-black uppercase tracking-tight text-camy-950">Librairie <span class="text-or-500">Camy</span></span>
        </span>
        <p class="text-lg font-black uppercase tracking-[0.25em] text-camy-600">Lire · Apprendre · Grandir</p>
    </header>

    <main class="relative h-[calc(100vh-104px)]">
        <div class="absolute -right-40 -top-40 size-[36rem] rounded-full border-[70px] border-camy-500/10"></div>
        <div class="absolute -bottom-48 -left-24 size-[40rem] rounded-full border-[80px] border-camy-400/5"></div>

        {{-- Accueil / attente --}}
        <section x-show="etat.statut === 'accueil'" x-transition.opacity class="relative flex h-full flex-col items-center justify-center text-center">
            <img src="{{ asset('images/logo.png') }}" alt="" class="mb-10 size-64 rounded-[3rem] bg-white p-6 shadow-2xl shadow-camy-500/30">
            <h1 class="text-7xl font-black tracking-tight">Karibu&nbsp;! <span class="text-or-300">Bienvenue</span></h1>
            <p class="mt-6 max-w-3xl text-2xl text-camy-100/80">Manuels scolaires, livres, fournitures et bureautique.</p>
            <p class="mt-10 inline-flex items-center gap-3 rounded-full bg-white/10 px-6 py-3 text-xl font-bold text-or">
                <x-heroicon-s-academic-cap class="size-7" /> Apportez la liste de votre école : nous préparons tout le colis
            </p>
        </section>

        {{-- Vente en cours --}}
        <section x-show="etat.statut === 'vente'" x-cloak class="relative grid h-full grid-cols-5 gap-8 p-10">
            <div class="col-span-3 flex flex-col overflow-hidden rounded-[2rem] bg-white/5 ring-1 ring-white/10">
                <div class="flex items-center justify-between border-b border-white/10 px-8 py-5">
                    <h2 class="text-2xl font-black uppercase tracking-tight">Vos articles</h2>
                    <p class="text-lg text-camy-200" x-show="etat.client" x-text="etat.client"></p>
                </div>
                <div class="flex-1 overflow-hidden" x-ref="liste" x-effect="etat.lignes && $nextTick(() => $refs.liste.scrollTop = $refs.liste.scrollHeight)">
                    <template x-for="(l, i) in etat.lignes || []" :key="i">
                        <div class="flex items-center justify-between gap-6 border-b border-white/5 px-8 py-4"
                             :class="l.nom === etat.derniere ? 'bg-camy-500/20' : ''">
                            <div class="min-w-0">
                                <p class="truncate text-2xl font-bold" x-text="l.nom"></p>
                                <p class="text-lg text-camy-200"><span x-text="qte(l.quantite)"></span> × <span x-text="kmf(l.prix)"></span></p>
                            </div>
                            <p class="whitespace-nowrap text-2xl font-black tabular-nums" x-text="kmf(l.total)"></p>
                        </div>
                    </template>
                </div>
            </div>

            <div class="col-span-2 flex flex-col justify-center gap-6">
                <div class="rounded-[2rem] bg-gradient-to-br from-or-400 to-or-600 p-10 shadow-2xl shadow-camy-500/30">
                    <p class="text-xl font-black uppercase tracking-[0.2em] text-camy-50/80">Total à payer</p>
                    <p class="mt-3 text-7xl font-black tabular-nums tracking-tight" x-text="kmf(etat.total)"></p>
                    <p class="mt-3 text-xl text-camy-50" x-show="etat.remise > 0">Remise : − <span x-text="kmf(etat.remise)"></span></p>
                </div>
                <div class="rounded-[2rem] bg-white/5 p-8 ring-1 ring-white/10" x-show="etat.verse > 0">
                    <div class="flex justify-between text-2xl"><span class="text-camy-200">Reçu</span><span class="font-black tabular-nums" x-text="kmf(etat.verse)"></span></div>
                    <div class="mt-3 flex justify-between text-3xl" x-show="etat.rendu > 0">
                        <span class="font-bold text-emerald-300">Monnaie</span><span class="font-black tabular-nums text-emerald-300" x-text="kmf(etat.rendu)"></span>
                    </div>
                </div>
            </div>
        </section>

        {{-- Merci --}}
        <section x-show="etat.statut === 'merci'" x-cloak x-transition.opacity class="relative flex h-full flex-col items-center justify-center text-center">
            <span class="mb-8 flex size-36 items-center justify-center rounded-full bg-emerald-400/15 text-emerald-300"><x-heroicon-o-check-circle class="size-24" /></span>
            <h1 class="text-7xl font-black tracking-tight">Marahaba&nbsp;! <span class="text-or-300">Merci</span></h1>
            <p class="mt-6 text-3xl text-camy-100">Total payé : <span class="font-black text-white" x-text="kmf(etat.total)"></span></p>
            <p class="mt-4 text-4xl font-black text-emerald-300" x-show="etat.rendu > 0">Votre monnaie : <span x-text="kmf(etat.rendu)"></span></p>
            <p class="mt-10 text-xl text-camy-200/80">Conservez votre ticket : il est nécessaire pour tout échange (48 h).</p>
        </section>
    </main>
    @livewireScripts
</body>
</html>
