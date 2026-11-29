<x-filament-panels::page>
    @php $jour = $this->jour(); @endphp
    <div class="flex flex-wrap items-center gap-3">
        <x-filament::icon-button icon="heroicon-o-chevron-left" wire:click="decaler(-1)" label="Jour précédent" color="gray" />
        <x-filament::input.wrapper class="w-44"><x-filament::input type="date" wire:model.live="date" :max="today()->toDateString()" /></x-filament::input.wrapper>
        <x-filament::icon-button icon="heroicon-o-chevron-right" wire:click="decaler(1)" label="Jour suivant" color="gray" :disabled="$jour->isToday()" />
        <span class="text-lg font-semibold">{{ ucfirst($jour->translatedFormat('l j F Y')) }}</span>
        <div class="ms-auto flex flex-wrap gap-2 text-sm">
            @foreach ($resume as $libelle => $n)
                <x-filament::badge color="gray">{{ $libelle }} : {{ $n }}</x-filament::badge>
            @endforeach
            @if ($nonPointes) <x-filament::badge color="warning">Non pointés : {{ $nonPointes }}</x-filament::badge> @endif
        </div>
    </div>

    <x-filament::section>
        @forelse ($employes as $e)
            @php $p = $pointages[$e->id] ?? null; @endphp
            <div class="flex flex-wrap items-center gap-3 border-b border-gray-100 py-3 last:border-0 dark:border-white/5" wire:key="emp-{{ $e->id }}-{{ $jour->toDateString() }}">
                <div class="w-48 shrink-0">
                    <p class="font-semibold">{{ $e->nom }}</p>
                    <p class="text-xs text-gray-500">
                        {{ $e->poste ?: '—' }}
                        @if ($p?->arrivee) · arrivé à {{ substr($p->arrivee, 0, 5) }} @endif
                        @if ($p?->estAutomatique()) <span title="Pointé automatiquement à sa connexion">· auto</span> @endif
                    </p>
                </div>
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($statuts as $s)
                        <x-filament::button size="xs" :color="$p?->statut === $s ? $s->getColor() : 'gray'" :outlined="$p?->statut !== $s"
                            wire:click="pointer({{ $e->id }}, '{{ $s->value }}')">{{ $s->getLabel() }}</x-filament::button>
                    @endforeach
                </div>
                <div class="ms-auto w-full sm:w-64">
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" placeholder="Note (motif, justificatif…)" wire:model="notes.{{ $e->id }}"
                            wire:keydown.enter="enregistrerNote({{ $e->id }})" x-on:blur="$wire.enregistrerNote({{ $e->id }})" />
                    </x-filament::input.wrapper>
                </div>
            </div>
        @empty
            <p class="text-sm text-gray-500">Aucun employé. Ajoutez-les dans Personnel → Employés.</p>
        @endforelse
    </x-filament::section>
    <p class="text-xs text-gray-500">Congé et maladie sont payés ; « Absent » retire une journée de salaire, « Demi-journée » une demi-journée.</p>
</x-filament-panels::page>
