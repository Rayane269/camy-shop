<?php

namespace App\Livewire\Caisse;

use App\Enums\ModePaiement;
use App\Models\SessionCaisse;
use App\Models\Vente;
use App\Models\VenteLigne;
use App\Services\CaisseService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.caisse')]
class DetailVente extends Component
{
    use AvecNotifications;

    public Vente $vente;

    /** Panneau « retour » ouvert (via « Scanner retour » ou le bouton). */
    #[Url(as: 'retour')]
    public bool $modeRetour = false;

    public array $quantitesRetour = [];

    public string $motif = '';

    public bool $remettreEnStock = true;

    public string $modeRemboursement = 'especes';

    // Encaissement d'un reste dû
    public $montantEncaisse = '';

    public string $modeEncaissement = 'especes';

    public string $referenceEncaissement = '';

    public function mount(Vente $vente): void
    {
        $this->vente = $vente;
        $this->preparer();
    }

    private function preparer(): void
    {
        $this->vente->load(['lignes', 'paiements.user', 'retours.lignes', 'client', 'user']);
        $this->quantitesRetour = $this->vente->lignes->mapWithKeys(fn (VenteLigne $l) => [$l->id => 0])->all();
        $this->montantEncaisse = $this->vente->resteDu() ?: '';
    }

    #[Computed]
    public function session(): ?SessionCaisse
    {
        return SessionCaisse::ouvertePour(auth()->user());
    }

    public function reimprimer(): void
    {
        $this->imprimerVente($this->vente);
    }

    /** Tout retourner d'un coup. */
    public function toutRetourner(): void
    {
        foreach ($this->vente->lignes as $l) {
            $this->quantitesRetour[$l->id] = $l->quantiteRetournable();
        }
    }

    public function retourner(CaisseService $caisse): void
    {
        $this->validate(['motif' => 'required|string|max:255'], [], ['motif' => 'motif du retour']);

        $retour = $this->executer(fn () => $caisse->retourner(
            $this->vente, $this->session, auth()->user(),
            $this->quantitesRetour, $this->motif, $this->remettreEnStock,
            ModePaiement::from($this->modeRemboursement),
        ));

        if ($retour) {
            $this->succes((float) $retour->montant_rembourse > 0
                ? 'À rembourser au client : '.number_format((float) $retour->montant_rembourse, 0, ',', ' ').' KMF'
                : 'Montant déduit du reste dû, aucun remboursement.', "Retour {$retour->numero} enregistré");
            $this->modeRetour = false;
            $this->motif = '';
            $this->vente->refresh();
            $this->preparer();
        }
    }

    public function encaisser(CaisseService $caisse): void
    {
        $this->validate(['montantEncaisse' => 'required|numeric|min:1'], [], ['montantEncaisse' => 'montant']);

        if (! $this->session) {
            $this->erreur('Ouvrez votre caisse pour encaisser.');

            return;
        }

        $paiement = $this->executer(fn () => $caisse->encaisser(
            $this->vente, $this->session, auth()->user(),
            ModePaiement::from($this->modeEncaissement), (float) $this->montantEncaisse, $this->referenceEncaissement ?: null,
        ));

        if ($paiement) {
            $this->succes(number_format((float) $paiement->montant, 0, ',', ' ').' KMF encaissés.', 'Paiement enregistré');
            $this->referenceEncaissement = '';
            $this->vente->refresh();
            $this->preparer();
        }
    }

    public function render()
    {
        return view('livewire.caisse.detail-vente', ['modes' => ModePaiement::options()])
            ->title('Vente '.$this->vente->numero);
    }
}
