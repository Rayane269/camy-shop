<div class="mx-auto max-w-md space-y-5">
    <h1 class="text-2xl font-black tracking-tight text-slate-900">Mon mot de passe</h1>

    @if ($fait)
        <div class="rounded-3xl bg-emerald-50 p-5 ring-1 ring-emerald-200">
            <p class="font-black text-emerald-700">Mot de passe changé.</p>
            <p class="text-sm text-emerald-800">Les autres appareils connectés à votre compte ont été déconnectés.</p>
            <a href="{{ $retour }}" wire:navigate class="btn-camy mt-4">Retour</a>
        </div>
    @endif

    <form wire:submit="enregistrer" class="space-y-4 rounded-3xl bg-white p-5 shadow-sm ring-1 ring-slate-200/70">
        <label class="block"><span class="etiquette">Mot de passe actuel</span>
            <input type="password" wire:model="actuel" class="champ mt-2" autocomplete="current-password">
            @error('actuel') <span class="mt-1 block text-sm font-semibold text-red-600">{{ $message }}</span> @enderror
        </label>
        <label class="block"><span class="etiquette">Nouveau mot de passe</span>
            <input type="password" wire:model="nouveau" class="champ mt-2" autocomplete="new-password">
            <span class="mt-1 block text-xs text-slate-400">8 caractères minimum, avec des lettres et des chiffres.</span>
            @error('nouveau') <span class="mt-1 block text-sm font-semibold text-red-600">{{ $message }}</span> @enderror
        </label>
        <label class="block"><span class="etiquette">Confirmer</span>
            <input type="password" wire:model="nouveau_confirmation" class="champ mt-2" autocomplete="new-password">
        </label>
        <button type="submit" class="btn-camy w-full py-3">Enregistrer</button>
    </form>
</div>
