<x-filament-panels::page>
    <div class="flex items-center gap-3">
        <span class="text-sm text-gray-500">Mois</span>
        <x-filament::input.wrapper class="w-56">
            <x-filament::input.select wire:model.live="mois">
                @foreach (\App\Filament\Pages\Paie::moisDisponibles() as $valeur => $libelle)
                    <option value="{{ $valeur }}">{{ $libelle }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
        <span class="text-xs text-gray-500">Retenue d'une journée d'absence = salaire ÷ {{ config('boutique.personnel.jours_par_mois') }}</span>
    </div>
    {{ $this->table }}
</x-filament-panels::page>
