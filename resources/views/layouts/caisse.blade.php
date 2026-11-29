@php
    $user = auth()->user();
    $session = \App\Models\SessionCaisse::ouvertePour($user);
    $liens = [
        ['route' => 'caisse.accueil', 'actif' => 'caisse.accueil', 'label' => 'Accueil', 'icone' => 'heroicon-o-home'],
        ['route' => 'caisse.vente', 'actif' => 'caisse.vente', 'label' => 'Nouvelle vente', 'icone' => 'heroicon-o-shopping-cart'],
        ['route' => 'caisse.ventes', 'actif' => 'caisse.ventes*', 'label' => 'Mes ventes', 'icone' => 'heroicon-o-receipt-percent'],
        ['route' => 'caisse.commandes', 'actif' => 'caisse.commandes', 'label' => 'Commandes', 'icone' => 'heroicon-o-bookmark'],
        ['route' => 'caisse.clients', 'actif' => 'caisse.clients', 'label' => 'Clients', 'icone' => 'heroicon-o-user-group'],
    ];
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if (app(\App\Services\Peripheriques\PosteCaisse::class)->afficheurActif())
        {{-- Afficheur client du poste Debian : l'état du panier lui est relayé par le serveur --}}
        <meta name="camy-afficheur" content="{{ route('caisse.afficheur') }}">
    @endif
    <title>{{ $title ?? 'Caisse' }} · Librairie Camy</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gradient-to-b from-camy-50/70 via-slate-50 to-slate-100 font-sans text-slate-800">

    {{-- ===================== BARRE DE NAVIGATION ===================== --}}
    <nav x-data="{ menu: false, retour: false }" class="sticky top-0 z-40 border-b border-slate-200/70 bg-white/90 backdrop-blur">
        <div class="mx-auto flex h-20 max-w-[1600px] items-center justify-between gap-4 px-4 sm:px-6">
            <div class="flex items-center gap-4 2xl:gap-6">
                <a href="{{ route('caisse.accueil') }}" wire:navigate class="shrink-0">
                    <span class="flex items-center gap-2">
                        <img src="{{ asset('images/logo-icone.png') }}" alt="Librairie Camy" class="h-11">
                        <span class="hidden text-lg font-black uppercase leading-none tracking-tight text-camy-950 2xl:block">Librairie<br><span class="text-or-500">Camy</span></span>
                    </span>
                </a>

                <div class="hidden items-center gap-1 lg:flex">
                    @foreach ($liens as $lien)
                        @php $actif = request()->routeIs($lien['actif']); @endphp
                        <a href="{{ route($lien['route']) }}" wire:navigate
                           @class([
                               'inline-flex items-center gap-2 whitespace-nowrap rounded-xl px-3 py-2.5 text-sm transition',
                               'bg-camy-50 font-black text-camy-700 ring-1 ring-camy-200' => $actif,
                               'font-bold text-slate-500 hover:bg-slate-50 hover:text-slate-800' => ! $actif,
                           ])>
                            <x-dynamic-component :component="$lien['icone']" class="size-5" />
                            {{ $lien['label'] }}
                        </a>
                    @endforeach

                    <button type="button" @click="retour = true" class="btn-danger ml-2 whitespace-nowrap text-xs uppercase tracking-widest">
                        <x-heroicon-o-qr-code class="size-4" /> Scanner retour
                    </button>
                </div>
            </div>

            <div class="flex items-center gap-3">
                {{-- État de la caisse --}}
                @if ($session)
                    <a href="{{ route('caisse.cloture') }}" wire:navigate class="hidden items-center gap-2 whitespace-nowrap rounded-xl bg-emerald-50 px-3 py-2 text-xs font-black uppercase tracking-wider text-emerald-700 ring-1 ring-emerald-200 2xl:inline-flex" title="Clôturer la caisse">
                        <span class="relative flex size-2.5"><span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-400 opacity-75"></span><span class="relative inline-flex size-2.5 rounded-full bg-emerald-500"></span></span>
                        Caisse ouverte
                    </a>
                @else
                    <a href="{{ route('caisse.accueil') }}" wire:navigate class="hidden items-center gap-2 whitespace-nowrap rounded-xl bg-slate-100 px-3 py-2 text-xs font-black uppercase tracking-wider text-slate-500 2xl:inline-flex">
                        <x-heroicon-o-lock-closed class="size-4" /> Caisse fermée
                    </a>
                @endif

                {{-- Affichage client (2e écran) --}}
                <button type="button" title="Ouvrir l'affichage client (2e écran)"
                        onclick="window.open('{{ route('caisse.affichage') }}', 'affichage-client', 'popup,width=1280,height=800')"
                        class="hidden size-11 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 hover:border-camy-200 hover:text-camy-600 md:inline-flex">
                    <x-heroicon-o-tv class="size-5" />
                </button>

                {{-- Utilisateur --}}
                <div x-data="{ ouvert: false }" class="relative">
                    <button type="button" @click="ouvert = !ouvert" @keydown.escape="ouvert = false"
                            class="flex items-center gap-3 rounded-2xl border border-slate-100 bg-slate-50 px-3 py-2 shadow-inner">
                        <div class="flex flex-col items-end leading-none">
                            <span class="text-[11px] font-black uppercase tracking-tight text-slate-800">{{ $user->name }}</span>
                            <span class="mt-1 text-[9px] font-bold uppercase tracking-widest text-camy-600">{{ $user->role->label() }}</span>
                        </div>
                        <span class="flex size-10 items-center justify-center rounded-xl bg-gradient-to-br from-camy-400 to-camy-600 text-sm font-black text-white">
                            {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
                        </span>
                    </button>
                    <div x-show="ouvert" x-cloak x-transition @click.outside="ouvert = false"
                         class="absolute right-0 mt-2 w-60 overflow-hidden rounded-2xl border border-slate-100 bg-white py-1 shadow-xl">
                        @if ($user->estAdmin())
                            <a href="/admin" class="flex items-center gap-2 px-4 py-3 text-sm font-bold text-slate-700 hover:bg-camy-50">
                                <x-heroicon-o-cog-6-tooth class="size-4 text-slate-400" /> Back-office (admin)
                            </a>
                        @endif
                        @if ($session)
                            <a href="{{ route('caisse.cloture') }}" wire:navigate class="flex items-center gap-2 px-4 py-3 text-sm font-bold text-slate-700 hover:bg-camy-50">
                                <x-heroicon-o-lock-closed class="size-4 text-slate-400" /> Clôturer ma caisse
                            </a>
                        @endif
                        <a href="{{ route('mot-de-passe') }}" wire:navigate class="flex items-center gap-2 px-4 py-3 text-sm font-bold text-slate-700 hover:bg-camy-50">
                            <x-heroicon-o-key class="size-4 text-slate-400" /> Mon mot de passe
                        </a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="flex w-full items-center gap-2 px-4 py-3 text-left text-sm font-bold text-red-600 hover:bg-red-50">
                                <x-heroicon-o-arrow-right-start-on-rectangle class="size-4" /> Déconnexion
                            </button>
                        </form>
                    </div>
                </div>

                <button type="button" @click="menu = !menu" class="inline-flex size-11 items-center justify-center rounded-xl bg-slate-50 text-slate-600 lg:hidden">
                    <x-heroicon-o-bars-3 class="size-6" />
                </button>
            </div>
        </div>

        {{-- Menu mobile / tablette --}}
        <div x-show="menu" x-cloak class="space-y-1 border-t border-slate-100 bg-white px-4 py-3 lg:hidden">
            @foreach ($liens as $lien)
                <a href="{{ route($lien['route']) }}" wire:navigate class="flex items-center gap-3 rounded-xl px-4 py-3 font-bold text-slate-700 hover:bg-camy-50">
                    <x-dynamic-component :component="$lien['icone']" class="size-5" /> {{ $lien['label'] }}
                </a>
            @endforeach
            <button type="button" @click="retour = true; menu = false" class="btn-danger w-full">
                <x-heroicon-o-qr-code class="size-4" /> Scanner retour
            </button>
        </div>

        {{-- Fenêtre « Scanner retour » : on scanne le code-barre du ticket --}}
        <div x-show="retour" x-cloak class="fixed inset-0 z-50 flex items-start justify-center bg-camy-950/50 p-4 pt-[15vh] backdrop-blur-sm" @keydown.escape.window="retour = false">
            <form method="GET" action="{{ route('caisse.ventes') }}" @click.outside="retour = false"
                  class="carte w-full max-w-md space-y-4 p-6">
                <div class="flex items-center gap-3">
                    <span class="flex size-11 items-center justify-center rounded-2xl bg-red-50 text-red-600"><x-heroicon-o-arrow-uturn-left class="size-6" /></span>
                    <div>
                        <h3 class="text-lg font-black uppercase tracking-tight">Retour client</h3>
                        <p class="text-sm text-slate-500">Scannez le code-barre du ticket ou tapez son numéro.</p>
                    </div>
                </div>
                <input type="text" name="retour" x-ref="champRetour" x-effect="retour && $nextTick(() => $refs.champRetour.focus())"
                       class="champ text-center font-mono text-lg tracking-widest" placeholder="V26-000123" autocomplete="off" required>
                <div class="flex gap-2">
                    <button type="button" @click="retour = false" class="btn-clair flex-1">Annuler</button>
                    <button type="submit" class="btn-danger flex-1">Rechercher</button>
                </div>
            </form>
        </div>
    </nav>

    {{-- ===================== CONTENU ===================== --}}
    <main class="mx-auto max-w-[1600px] px-4 py-6 sm:px-6 sm:py-8">
        {{ $slot }}
    </main>

    {{-- ===================== NOTIFICATIONS ===================== --}}
    <div x-data="{
            toasts: [],
            ajouter(t) { const id = Date.now() + Math.random(); this.toasts.push({ id, ...t }); setTimeout(() => this.retirer(id), t.duree ?? (t.type === 'erreur' ? 9000 : 5000)); },
            retirer(id) { this.toasts = this.toasts.filter(t => t.id !== id); },
         }"
         x-init="
            @if (session('succes')) ajouter({ type: 'succes', message: @js(session('succes')) }); @endif
            @if (session('erreur')) ajouter({ type: 'erreur', message: @js(session('erreur')) }); @endif
         "
         @toast.window="ajouter($event.detail)"
         class="pointer-events-none fixed right-4 top-24 z-50 flex w-full max-w-sm flex-col gap-3">
        <template x-for="t in toasts" :key="t.id">
            <div x-transition class="pointer-events-auto flex items-start gap-3 rounded-2xl border bg-white p-4 shadow-xl"
                 :class="t.type === 'erreur' ? 'border-red-200' : (t.type === 'info' ? 'border-camy-200' : 'border-emerald-200')">
                <span class="mt-0.5 size-2.5 shrink-0 rounded-full" :class="t.type === 'erreur' ? 'bg-red-500' : (t.type === 'info' ? 'bg-camy-500' : 'bg-emerald-500')"></span>
                <div class="flex-1">
                    <p class="text-sm font-black" x-text="t.titre ?? (t.type === 'erreur' ? 'Opération refusée' : 'C\'est fait')"></p>
                    <p class="text-sm text-slate-600" x-text="t.message"></p>
                </div>
                <button type="button" @click="retirer(t.id)" class="text-slate-300 hover:text-slate-600">&times;</button>
            </div>
        </template>
    </div>
</body>
</html>
