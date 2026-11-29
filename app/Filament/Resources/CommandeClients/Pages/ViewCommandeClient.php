<?php

namespace App\Filament\Resources\CommandeClients\Pages;

use App\Enums\ModePaiement;
use App\Enums\StatutCommandeClient;
use App\Filament\Resources\CommandeClients\CommandeClientResource;
use App\Filament\Resources\Ventes\VenteResource;
use App\Filament\Support\Whatsapp;
use App\Models\Depot;
use App\Models\SessionCaisse;
use App\Services\AcompteService;
use App\Services\CommandeClientService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use InvalidArgumentException;
use RuntimeException;

class ViewCommandeClient extends ViewRecord
{
    protected static string $resource = CommandeClientResource::class;

    public function getTitle(): string
    {
        return 'Commande '.$this->record->numero;
    }

    protected function getHeaderActions(): array
    {
        $ouverte = fn () => $this->record->statut->ouverte();

        return [
            Whatsapp::action('commande_prete', 'Prévenir (WhatsApp)', fn ($record) => $record->statut === StatutCommandeClient::Prete),

            Action::make('acompte')
                ->label('Verser un acompte')
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('gray')
                ->visible($ouverte)
                ->modalDescription(fn () => 'Reste à payer : '.number_format($this->record->resteAPayer(), 0, ',', ' ').' KMF. Les espèces exigent une caisse ouverte.')
                ->schema([
                    Select::make('mode')->label('Moyen')->options(ModePaiement::argent())->default(ModePaiement::Virement->value)->required(),
                    TextInput::make('montant')->numeric()->minValue(1)->required()->suffix('KMF')->default(fn () => $this->record->resteAPayer()),
                    TextInput::make('reference')->label('Référence (virement, chèque, MVola…)'),
                ])
                ->action(fn (array $data, AcompteService $service) => $this->executer(fn () => $service->verser(
                    $this->record->client, (float) $data['montant'], ModePaiement::from($data['mode']), auth()->user(),
                    SessionCaisse::ouvertePour(auth()->user()), $this->record, $data['reference'] ?? null,
                ), 'Acompte enregistré')),

            Action::make('prete')
                ->label('Marquer prête')
                ->icon(Heroicon::OutlinedCheck)
                ->color('info')
                ->visible(fn () => $this->record->statut === StatutCommandeClient::EnCours)
                ->action(fn (CommandeClientService $service) => $this->executer(fn () => $service->marquerPrete($this->record), 'Commande prête : prévenez le client')),

            Action::make('facturer')
                ->label('Facturer et livrer')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('success')
                ->visible($ouverte)
                ->modalDescription('Pour une école ou une administration : facture avec l\'acompte déjà versé, le reste à l\'échéance. Un particulier se livre plutôt à la caisse.')
                ->schema([
                    Select::make('depot_id')->label('Dépôt de sortie')
                        ->options(fn () => Depot::where('actif', true)->orderByDesc('principal')->pluck('nom', 'id'))
                        ->default(fn () => Depot::principal()?->id)->required(),
                    TextInput::make('reference_client')->label('N° du bon de commande du client'),
                    DatePicker::make('echeance')->label('Échéance du reste')->default(fn () => today()->addDays((int) config('boutique.echeance_facture', 30)))->required(),
                ])
                ->action(function (array $data, CommandeClientService $service) {
                    $vente = $this->executer(fn () => $service->facturer(
                        $this->record, auth()->user(), Depot::findOrFail($data['depot_id']), Carbon::parse($data['echeance']), $data['reference_client'] ?? null,
                    ));
                    if ($vente) {
                        Notification::make()->success()->title("Facture {$vente->numero} créée")->send();
                        $this->redirect(VenteResource::getUrl('view', ['record' => $vente]));
                    }
                }),

            Action::make('annuler')
                ->label('Annuler')
                ->icon(Heroicon::OutlinedXMark)
                ->color('danger')
                ->visible($ouverte)
                ->requiresConfirmation()
                ->modalDescription('Les acomptes restent sur le compte du client : à utiliser sur un achat ou à lui rendre (caisse › Commandes).')
                ->action(fn (CommandeClientService $service) => $this->executer(fn () => $service->annuler($this->record), 'Commande annulée')),

            Action::make('vente')
                ->label('Voir la vente')
                ->icon(Heroicon::OutlinedReceiptPercent)
                ->visible(fn () => $this->record->vente_id !== null)
                ->url(fn () => VenteResource::getUrl('view', ['record' => $this->record->vente_id])),
        ];
    }

    private function executer(callable $operation, ?string $succes = null): mixed
    {
        try {
            $resultat = $operation();
        } catch (InvalidArgumentException|RuntimeException $e) {
            Notification::make()->danger()->title('Opération refusée')->body($e->getMessage())->persistent()->send();

            return null;
        }
        if ($succes) {
            Notification::make()->success()->title($succes)->send();
        }
        $this->record->refresh();

        return $resultat;
    }
}
