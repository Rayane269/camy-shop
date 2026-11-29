<?php

namespace App\Livewire\Caisse;

use App\Models\CommandeClient;
use App\Models\SessionCaisse;
use App\Models\Vente;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.caisse')]
#[Title('Mes ventes')]
class MesVentes extends Component
{
    use AvecNotifications, WithPagination;

    #[Url(as: 'q')]
    public string $recherche = '';

    /** jour | session | credit | tout */
    #[Url]
    public string $filtre = 'jour';

    public function mount()
    {
        // « Scanner retour » : /ventes?retour=V26-000123 ouvre directement la vente
        if ($numero = trim((string) request('retour'))) {
            $vente = Vente::where('numero', strtoupper($numero))->first();
            // Reçu d'acompte scanné par erreur ici : on ouvre la livraison de la commande
            $commande = $vente ? null : CommandeClient::where('numero', strtoupper($numero))->first();
            if ($commande?->statut->ouverte()) {
                return $this->redirectRoute('caisse.vente', ['commande' => $commande->id], navigate: true);
            }
            if ($vente) {
                return $this->redirectRoute('caisse.ventes.show', ['vente' => $vente, 'retour' => 1], navigate: true);
            }
            session()->flash('erreur', "Aucune vente avec le numéro « {$numero} ».");
            $this->recherche = $numero;
            $this->filtre = 'tout';
        }
    }

    public function updating($propriete): void
    {
        if (in_array($propriete, ['recherche', 'filtre'])) {
            $this->resetPage();
        }
    }

    public function render()
    {
        $session = SessionCaisse::ouvertePour(auth()->user());

        $ventes = Vente::query()
            ->with('client')
            ->when($this->filtre === 'jour', fn ($q) => $q->whereDate('created_at', today()))
            ->when($this->filtre === 'session', fn ($q) => $q->where('session_caisse_id', $session?->id ?? 0))
            ->when($this->filtre === 'credit', fn ($q) => $q->aCredit())
            ->when(trim($this->recherche) !== '', function ($q) {
                $t = trim($this->recherche);
                $q->where(fn ($q) => $q->whereLike('numero', "%{$t}%")
                    ->orWhereHas('client', fn ($c) => $c->whereLike('nom', "%{$t}%")->orWhereLike('telephone', "%{$t}%")));
            })
            ->latest('id')
            ->paginate(15);

        return view('livewire.caisse.mes-ventes', compact('ventes'));
    }
}
