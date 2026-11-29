<?php

namespace App\Livewire\Caisse;

use App\Enums\ModePaiement;
use App\Enums\StatutCommandeClient;
use App\Models\Acompte;
use App\Models\Client;
use App\Models\CommandeClient;
use App\Models\SessionCaisse;
use App\Services\AcompteService;
use App\Services\CommandeClientService;
use App\Services\MessageService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Commandes clients au comptoir : réservations de manuels, colis de rentrée.
 * Verser un acompte, prévenir le client, livrer (→ écran de vente), annuler, rendre l'acompte.
 */
#[Layout('layouts.caisse')]
#[Title('Commandes')]
class Commandes extends Component
{
    use AvecNotifications, WithPagination;

    #[Url(as: 'q')]
    public string $recherche = '';

    /** ouvertes | pretes | toutes */
    #[Url]
    public string $filtre = 'ouvertes';

    /** Commande dont le formulaire d'acompte est ouvert. */
    public ?int $acompteSur = null;

    public $montant = '';

    public string $mode = 'especes';

    public string $reference = '';

    public function updating($propriete): void
    {
        if (in_array($propriete, ['recherche', 'filtre'])) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function session(): ?SessionCaisse
    {
        return SessionCaisse::ouvertePour(auth()->user());
    }

    /** Scan du code-barre du reçu d'acompte : ouvre directement la livraison. */
    public function scanner(?string $code = null): void
    {
        $code = strtoupper(trim($code ?? $this->recherche));
        $commande = CommandeClient::where('numero', $code)->first();
        if ($commande && $commande->statut->ouverte()) {
            $this->redirectRoute('caisse.vente', ['commande' => $commande->id], navigate: true);
        }
    }

    public function ouvrirAcompte(int $id): void
    {
        $commande = CommandeClient::find($id);
        $this->acompteSur = $id;
        $this->montant = $commande?->resteAPayer() ?: '';
        $this->mode = ModePaiement::Especes->value;
        $this->reference = '';
    }

    public function verserAcompte(AcompteService $service): void
    {
        $this->validate(['montant' => 'required|numeric|min:1'], [], ['montant' => 'montant']);
        $commande = CommandeClient::with('client')->findOrFail($this->acompteSur);

        $acompte = $this->executer(fn () => $service->verser(
            $commande->client, (float) $this->montant, ModePaiement::from($this->mode), auth()->user(),
            $this->session, $commande, $this->reference ?: null,
        ));

        if ($acompte) {
            $this->succes('Reste à la livraison : '.number_format($commande->resteAPayer(), 0, ',', ' ').' KMF', "Acompte {$acompte->numero} enregistré");
            $this->imprimerAcompte($acompte, ouvrirTiroir: $acompte->mode === ModePaiement::Especes);
            $this->acompteSur = null;
        }
    }

    public function marquerPrete(int $id, CommandeClientService $service): void
    {
        $commande = CommandeClient::findOrFail($id);
        if ($this->executer(fn () => $service->marquerPrete($commande))) {
            $url = app(MessageService::class)->url('commande_prete', $commande);
            $this->succes($url ? 'Prévenez le client avec le bouton WhatsApp.' : 'Pas de téléphone : appelez le client.', "Commande {$commande->numero} prête");
        }
    }

    public function annuler(int $id, CommandeClientService $service): void
    {
        $commande = CommandeClient::findOrFail($id);
        if ($this->executer(fn () => $service->annuler($commande))) {
            $solde = $commande->client->soldeAcompte();
            $this->succes($solde > 0 ? 'L\'acompte ('.number_format($solde, 0, ',', ' ').' KMF) reste au client : à utiliser sur un achat ou à rendre.' : 'Aucun acompte versé.', "Commande {$commande->numero} annulée");
        }
    }

    /** Rend au client son solde d'acompte (commande annulée). */
    public function rendreAcompte(int $clientId, AcompteService $service): void
    {
        $client = Client::findOrFail($clientId);
        $acompte = $this->executer(fn () => $service->rembourser($client, $client->soldeAcompte(), ModePaiement::Especes, auth()->user(), $this->session));
        if ($acompte) {
            $this->succes(number_format(abs((float) $acompte->montant), 0, ',', ' ').' KMF rendus en espèces.', 'Acompte remboursé');
            $this->imprimerAcompte($acompte, ouvrirTiroir: true);
        }
    }

    public function reimprimer(int $acompteId): void
    {
        if ($acompte = Acompte::find($acompteId)) {
            $this->imprimerAcompte($acompte);
        }
    }

    public function render()
    {
        $commandes = CommandeClient::query()
            ->with(['client', 'acomptes'])
            ->when($this->filtre === 'ouvertes', fn ($q) => $q->ouvertes())
            ->when($this->filtre === 'pretes', fn ($q) => $q->where('statut', StatutCommandeClient::Prete))
            ->when(trim($this->recherche) !== '', function ($q) {
                $t = trim($this->recherche);
                $q->where(fn ($q) => $q->whereLike('numero', "%{$t}%")
                    ->orWhereHas('client', fn ($c) => $c->whereLike('nom', "%{$t}%")->orWhereLike('telephone', "%{$t}%")));
            })
            ->orderByRaw('CASE statut WHEN ? THEN 0 WHEN ? THEN 1 ELSE 2 END', [StatutCommandeClient::Prete->value, StatutCommandeClient::EnCours->value])
            ->latest('id')
            ->paginate(15);

        return view('livewire.caisse.commandes', [
            'commandes' => $commandes,
            'modes' => ModePaiement::argent(),
            'messages' => app(MessageService::class),
        ]);
    }
}
