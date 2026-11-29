<?php

namespace App\Filament\Resources\ListeScolaires\Pages;

use App\Enums\ModePaiement;
use App\Enums\StatutDevis;
use App\Enums\TypeClient;
use App\Filament\Resources\CommandeClients\CommandeClientResource;
use App\Filament\Resources\Devis\DevisResource;
use App\Filament\Resources\ListeScolaires\ListeScolaireResource;
use App\Models\Client;
use App\Models\Devis;
use App\Models\ListeScolaire;
use App\Models\SessionCaisse;
use App\Services\CommandeClientService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Fieldset;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class ViewListeScolaire extends ViewRecord
{
    protected static string $resource = ListeScolaireResource::class;

    public function getTitle(): string
    {
        return $this->record->niveau.' — '.$this->record->ecole;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('imprimer')
                ->label('Imprimer (avec prix)')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn () => route('documents.liste', $this->record))
                ->openUrlInNewTab(),

            Action::make('commande')
                ->label('Commande de colis')
                ->icon(Heroicon::OutlinedGift)
                ->color('warning')
                ->modalDescription('Colis complet de la liste, préparé à l\'avance et payé par acomptes. Le stock sortira à la livraison.')
                ->schema([
                    Select::make('client_id')
                        ->label('Client (parent ou école)')
                        ->options(fn () => Client::where('nom', '!=', Client::COMPTOIR)->orderBy('nom')->pluck('nom', 'id'))
                        ->default(fn () => $this->record->client_id)
                        ->searchable()
                        ->required(),
                    TextInput::make('colis')->label('Nombre de colis (élèves)')->numeric()->minValue(1)->default(1)->required(),
                    Toggle::make('facultatifs')->label('Inclure les articles facultatifs'),
                    DatePicker::make('date_prevue')->label('À livrer le'),
                    Fieldset::make('Premier acompte (facultatif)')->columns(3)->schema([
                        Select::make('mode')->label('Moyen')->options(ModePaiement::argent())->default(ModePaiement::Mvola->value),
                        TextInput::make('montant')->numeric()->minValue(0)->suffix('KMF'),
                        TextInput::make('reference')->label('Référence'),
                    ]),
                ])
                ->action(function (array $data, CommandeClientService $service) {
                    $n = max(1, (int) $data['colis']);
                    $lignes = array_map(fn ($l) => ['produit_id' => $l['produit_id'], 'quantite' => $l['quantite'] * $n],
                        $service->lignesDepuisListe($this->record, (bool) ($data['facultatifs'] ?? false)));

                    try {
                        $commande = $service->creer(
                            Client::findOrFail($data['client_id']), $lignes, auth()->user(), $this->record,
                            filled($data['date_prevue'] ?? null) ? Carbon::parse($data['date_prevue']) : null,
                            $n > 1 ? "{$n} colis {$this->record->niveau}" : null,
                            ['mode' => $data['mode'] ?? null, 'montant' => (float) ($data['montant'] ?? 0), 'reference' => $data['reference'] ?? null],
                            SessionCaisse::ouvertePour(auth()->user()),
                        );
                    } catch (InvalidArgumentException|RuntimeException $e) {
                        Notification::make()->danger()->title('Commande impossible')->body($e->getMessage())->send();

                        return;
                    }
                    Notification::make()->success()->title("Commande {$commande->numero} créée")->send();
                    $this->redirect(CommandeClientResource::getUrl('view', ['record' => $commande]));
                }),

            ActionGroup::make([
                Action::make('proforma')
                    ->label('Proforma pour l\'école')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->visible(fn () => auth()->user()->estAdmin())
                    ->modalDescription('Proforma au prix gros pour équiper toute la classe.')
                    ->schema([
                        Select::make('client_id')->label('Client')
                            ->options(fn () => Client::whereIn('type', [TypeClient::Ecole, TypeClient::Administration, TypeClient::Entreprise])->orderBy('nom')->pluck('nom', 'id'))
                            ->default(fn () => $this->record->client_id)->searchable()->required(),
                        TextInput::make('eleves')->label('Nombre d\'élèves')->numeric()->minValue(1)->required(),
                        Toggle::make('facultatifs')->label('Inclure les articles facultatifs'),
                    ])
                    ->action(function (array $data) {
                        $devis = $this->creerProforma(Client::findOrFail($data['client_id']), (int) $data['eleves'], (bool) ($data['facultatifs'] ?? false));
                        Notification::make()->success()->title("Proforma {$devis->numero} créée")->send();
                        $this->redirect(DevisResource::getUrl('edit', ['record' => $devis]));
                    }),
                Action::make('dupliquer')
                    ->label('Copier pour l\'année suivante')
                    ->icon(Heroicon::OutlinedDocumentDuplicate)
                    ->requiresConfirmation()
                    ->modalDescription(fn () => 'Crée la liste '.ListeScolaire::anneeSuivante($this->record->annee_scolaire).' à vérifier avec l\'école (manuels changés, nouvelles éditions…).')
                    ->action(function () {
                        $annee = ListeScolaire::anneeSuivante($this->record->annee_scolaire);
                        $existe = ListeScolaire::where(['ecole' => $this->record->ecole, 'niveau' => $this->record->niveau, 'annee_scolaire' => $annee])->first();
                        $copie = $existe ?? DB::transaction(function () use ($annee) {
                            $copie = $this->record->replicate()->fill(['annee_scolaire' => $annee]);
                            $copie->save();
                            foreach ($this->record->lignes as $l) {
                                $copie->lignes()->create($l->only(['produit_id', 'designation', 'quantite', 'facultatif', 'ordre']));
                            }

                            return $copie;
                        });
                        Notification::make()->success()->title($existe ? 'La liste existe déjà' : "Liste {$annee} créée")->send();
                        $this->redirect(ListeScolaireResource::getUrl('edit', ['record' => $copie]));
                    }),
            ])->label('Plus')->button()->color('gray'),

            EditAction::make(),
        ];
    }

    private function creerProforma(Client $client, int $eleves, bool $facultatifs): Devis
    {
        return DB::transaction(function () use ($client, $eleves, $facultatifs) {
            $devis = Devis::create([
                'client_id' => $client->id,
                'user_id' => auth()->id(),
                'objet' => "Liste {$this->record->niveau} {$this->record->annee_scolaire} — {$eleves} élèves",
                'statut' => StatutDevis::Brouillon,
                'date_devis' => today(),
                'valable_jusqu_au' => today()->addDays((int) config('boutique.validite_devis', 30)),
                'conditions' => config('boutique.conditions_devis'),
            ]);
            $ordre = 0;
            foreach ($this->record->lignes()->with('produit')->get() as $l) {
                if (! $l->produit || ($l->facultatif && ! $facultatifs)) {
                    continue;
                }
                $qte = (float) $l->quantite * $eleves;
                $devis->lignes()->create([
                    'produit_id' => $l->produit_id, 'designation' => $l->produit->nom, 'quantite' => $qte,
                    'prix_unitaire' => $client->prixPour($l->produit, $qte), 'ordre' => $ordre++,
                ]);
            }
            $devis->recalculer();

            return $devis;
        });
    }
}
