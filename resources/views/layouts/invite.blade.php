<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Connexion · Librairie Camy</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen font-sans text-slate-800">
    <div class="grid min-h-screen lg:grid-cols-2">
        {{-- Panneau de marque --}}
        <div class="relative hidden overflow-hidden bg-gradient-to-br from-camy-500 via-camy-700 to-camy-950 lg:flex lg:flex-col lg:justify-between lg:p-12">
            <div class="absolute -right-24 -top-24 size-96 rounded-full border-[40px] border-white/5"></div>
            <div class="absolute -bottom-32 -left-16 size-[28rem] rounded-full border-[50px] border-camy-300/10"></div>
            <div class="relative flex items-center gap-3">
                <span class="flex size-14 items-center justify-center rounded-2xl bg-white p-1.5 shadow-lg"><img src="{{ asset('images/logo-icone.png') }}" alt=""></span>
                <span class="text-xl font-black uppercase tracking-tight text-white">Librairie <span class="text-or-300">Camy</span></span>
            </div>
            <div class="relative">
                <p class="mb-4 inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-bold uppercase tracking-widest text-camy-100">
                    <x-heroicon-s-book-open class="size-4 text-or" /> Livres · Fournitures · Bureautique
                </p>
                <h1 class="text-5xl font-black leading-tight tracking-tight text-white">Lire,<br>apprendre,<br><span class="text-or-300">grandir.</span></h1>
                <p class="mt-4 max-w-md text-camy-100/80">Gestion de la librairie : caisse, stock, listes scolaires, écoles et administrations.</p>
            </div>
            <p class="relative text-xs font-bold uppercase tracking-widest text-camy-200/60">Moroni Iroungoudjani · Comores</p>
        </div>

        {{-- Formulaire --}}
        <div class="flex items-center justify-center bg-gradient-to-b from-camy-50 to-white p-6">
            <div class="w-full max-w-md">
                <img src="{{ asset('images/logo.png') }}" alt="Librairie Camy" class="mx-auto mb-8 h-32 lg:hidden">
                {{ $slot }}
            </div>
        </div>
    </div>
</body>
</html>
