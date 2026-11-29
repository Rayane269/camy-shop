<div>
    <h2 class="text-3xl font-black uppercase tracking-tight text-slate-900">Connexion</h2>
    <p class="mt-1 text-slate-500">Identifiez-vous pour accéder à votre espace.</p>

    @if (session('erreur'))
        <p class="mt-6 rounded-xl bg-red-50 p-3 text-sm font-semibold text-red-700 ring-1 ring-red-200">{{ session('erreur') }}</p>
    @endif

    <form wire:submit="connecter" class="mt-8 space-y-5">
        <label class="block">
            <span class="etiquette">Adresse email</span>
            <input type="email" wire:model="email" class="champ mt-2" autocomplete="username" autofocus required>
            @error('email') <span class="mt-2 block text-sm font-semibold text-red-600">{{ $message }}</span> @enderror
        </label>

        <label class="block" x-data="{ voir: false }">
            <span class="etiquette">Mot de passe</span>
            <div class="relative mt-2">
                <input type="password" :type="voir ? 'text' : 'password'" wire:model="password" class="champ pr-12" autocomplete="current-password" required>
                <button type="button" @click="voir = !voir" class="absolute inset-y-0 right-0 px-4 text-slate-400 hover:text-camy-600" tabindex="-1">
                    <x-heroicon-o-eye class="size-5" x-show="!voir" />
                    <x-heroicon-o-eye-slash class="size-5" x-show="voir" x-cloak />
                </button>
            </div>
        </label>

        <label class="flex items-center gap-2 text-sm font-semibold text-slate-600">
            <input type="checkbox" wire:model="seSouvenir" class="size-4 rounded border-slate-300 text-camy-600 focus:ring-camy-400">
            Se souvenir de moi
        </label>

        <button type="submit" class="btn-camy w-full py-4 text-base uppercase tracking-widest" wire:loading.attr="disabled">
            <span wire:loading.remove>Se connecter</span>
            <span wire:loading>Connexion…</span>
        </button>
    </form>
</div>
