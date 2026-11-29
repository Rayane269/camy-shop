<?php

namespace App\Livewire\Caisse;

use App\Enums\CategorieOperation;
use App\Enums\ModePaiement;
use App\Models\SessionCaisse;
use App\Services\CaisseService;
use App\Services\TresorerieService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.caisse')]
#[Title('Clôture de caisse')]
class Cloture extends Component
{
    use AvecNotifications;

    public $especesComptees = '';

    public string $notes = '';

    /** Session venant d'être clôturée (affichage du résultat). */
    public ?int $sessionClotureeId = null;

    /** Comptage billet par billet (facultatif) : [valeur => nombre] */
    public array $billets = [10000 => '', 5000 => '', 2000 => '', 1000 => '', 500 => '', 100 => '', 50 => '', 25 => ''];

    #[Computed]
    public function session(): ?SessionCaisse
    {
        return SessionCaisse::ouvertePour(auth()->user());
    }

    #[Computed]
    public function sessionCloturee(): ?SessionCaisse
    {
        return $this->sessionClotureeId ? SessionCaisse::find($this->sessionClotureeId) : null;
    }

    /** Le total du comptage billet par billet remplit le champ « espèces comptées ». */
    public function updatedBillets(): void
    {
        $total = 0;
        foreach ($this->billets as $valeur => $nombre) {
            $total += (int) $valeur * max(0, (int) ($nombre ?: 0));
        }
        $this->especesComptees = $total ?: '';
    }

    // Sortie de caisse (petite dépense payée avec l'argent du tiroir)
    public string $sortieCategorie = 'transport';

    public $sortieMontant = '';

    public string $sortieLibelle = '';

    public function ajouterSortie(TresorerieService $tresorerie): void
    {
        $this->validate([
            'sortieMontant' => 'required|numeric|min:1',
            'sortieLibelle' => 'required|string|max:150',
        ], [], ['sortieMontant' => 'montant', 'sortieLibelle' => 'motif']);

        $ok = $this->executer(fn () => $tresorerie->sortieDeCaisse($this->session, CategorieOperation::from($this->sortieCategorie),
            (float) $this->sortieMontant, $this->sortieLibelle, auth()->user()));

        if ($ok) {
            $this->reset('sortieMontant', 'sortieLibelle');
            $this->dispatch('sortie-ajoutee');
            $this->succes('Les espèces attendues ont été mises à jour.', 'Sortie enregistrée');
        }
    }

    public function cloturer(CaisseService $caisse): void
    {
        $this->validate(['especesComptees' => 'required|numeric|min:0'], [], ['especesComptees' => 'espèces comptées']);

        $session = $this->executer(fn () => $caisse->cloturer($this->session, (float) $this->especesComptees, $this->notes ?: null));

        if ($session) {
            $this->sessionClotureeId = $session->id;
            unset($this->session, $this->sessionCloturee);
            $this->succes('Le rapport sera envoyé par email dès qu\'internet est disponible.', 'Caisse clôturée');
        }
    }

    public function render()
    {
        $session = $this->session;
        // Encaissements par moyen : ventes + acomptes versés (les acomptes remboursés sont déduits)
        $parMode = $session?->totauxParMode() ?? [];
        foreach ($session?->acomptesParMode() ?? [] as $mode => $montant) {
            $parMode[$mode] = ($parMode[$mode] ?? 0) + $montant;
        }

        return view('livewire.caisse.cloture', [
            'parMode' => $parMode,
            'rembourse' => $session?->remboursementsParMode() ?? [],
            'attendues' => $session?->especesAttendues() ?? 0,
            'modes' => ModePaiement::cases(),
            'sorties' => $session?->sorties()->orderBy('id')->get() ?? collect(),
        ]);
    }
}
