<?php

namespace App\Livewire\Caisse;

use App\Enums\Ile;
use App\Enums\TypeClient;
use App\Models\Client;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.caisse')]
#[Title('Clients')]
class Clients extends Component
{
    use AvecNotifications, WithPagination;

    #[Url(as: 'q')]
    public string $recherche = '';

    #[Url]
    public bool $avecCredit = false;

    public bool $formulaire = false;

    public string $nom = '';

    public string $telephone = '';

    public string $type = 'particulier';

    public string $ile = 'ngazidja';

    public string $localite = '';

    public function updating($propriete): void
    {
        if (in_array($propriete, ['recherche', 'avecCredit'])) {
            $this->resetPage();
        }
    }

    public function creer(): void
    {
        $donnees = $this->validate([
            'nom' => 'required|string|max:255',
            'telephone' => ['nullable', 'string', 'max:30', Rule::unique('clients', 'telephone')],
            'type' => ['required', Rule::enum(TypeClient::class)],
            'ile' => ['nullable', Rule::enum(Ile::class)],
            'localite' => 'nullable|string|max:255',
        ], [], ['telephone' => 'téléphone']);

        $client = Client::create(array_map(fn ($v) => $v === '' ? null : $v, $donnees));

        $this->reset(['nom', 'telephone', 'localite', 'formulaire']);
        $this->recherche = $client->nom;
        $this->succes("Client « {$client->nom} » enregistré.");
    }

    public function render()
    {
        // Encours = somme des restes dus sur les ventes du client
        $encours = DB::table('ventes')
            ->selectRaw('client_id, SUM((total - total_retourne) - (montant_paye - montant_rembourse)) as encours')
            ->whereRaw('(total - total_retourne) - (montant_paye - montant_rembourse) > 0.009')
            ->groupBy('client_id');

        $clients = Client::query()
            ->where('nom', '!=', Client::COMPTOIR)
            ->leftJoinSub($encours, 'credits', 'credits.client_id', '=', 'clients.id')
            ->select('clients.*', DB::raw('COALESCE(credits.encours, 0) as encours'))
            ->when(trim($this->recherche) !== '', function ($q) {
                $t = trim($this->recherche);
                $q->where(fn ($q) => $q->whereLike('nom', "%{$t}%")->orWhereLike('telephone', "%{$t}%"));
            })
            ->when($this->avecCredit, fn ($q) => $q->whereNotNull('credits.encours'))
            ->orderByDesc(DB::raw('COALESCE(credits.encours, 0)'))
            ->orderBy('nom')
            ->paginate(15);

        return view('livewire.caisse.clients', [
            'clients' => $clients,
            'types' => TypeClient::options(),
            'iles' => Ile::options(),
        ]);
    }
}
