<?php

namespace App\Livewire\Caisse;

use App\Enums\ModePaiement;
use App\Models\Depot;
use App\Models\SessionCaisse;
use App\Models\Vente;
use App\Services\CaisseService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.caisse')]
#[Title('Accueil')]
class Accueil extends Component
{
    use AvecNotifications;

    public ?int $depotId = null;

    public $fondInitial = '';

    public function mount(): void
    {
        $this->depotId = Depot::principal()?->id;
    }

    #[Computed]
    public function session(): ?SessionCaisse
    {
        return SessionCaisse::ouvertePour(auth()->user());
    }

    public function ouvrir(CaisseService $caisse)
    {
        $this->validate([
            'depotId' => 'required|exists:depots,id',
            'fondInitial' => 'required|numeric|min:0',
        ], [], ['depotId' => 'dépôt', 'fondInitial' => 'fond de caisse']);

        $session = $this->executer(fn () => $caisse->ouvrir(auth()->user(), Depot::findOrFail($this->depotId), (float) $this->fondInitial));

        if ($session) {
            session()->flash('succes', 'Caisse ouverte. Bonne journée de vente !');

            return $this->redirectRoute('caisse.vente', navigate: true);
        }
    }

    public function render()
    {
        $session = $this->session;
        $stats = null;
        $ventes = collect();

        if ($session) {
            $ventesSession = $session->ventes();
            $parMode = $session->totauxParMode();
            $stats = [
                'nb' => (clone $ventesSession)->count(),
                'ca' => (float) (clone $ventesSession)->sum('total'),
                'credit' => (float) (clone $ventesSession)->get()->sum(fn (Vente $v) => $v->resteDu()),
                'especes' => $session->especesAttendues(),
                'mobile' => ($parMode[ModePaiement::HuriMoney->value] ?? 0) + ($parMode[ModePaiement::Mvola->value] ?? 0),
            ];
            $ventes = $session->ventes()->with('client')->latest('id')->limit(8)->get();
        }

        return view('livewire.caisse.accueil', [
            'stats' => $stats,
            'ventes' => $ventes,
            'depots' => Depot::where('actif', true)->orderByDesc('principal')->get(),
            'creditsClients' => Vente::aCredit()->count(),
        ]);
    }
}
