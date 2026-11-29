<?php

namespace App\Filament\Resources\CommandeAchats\Pages;

use App\Enums\ModePaiement;
use App\Enums\StatutCommandeAchat;
use App\Filament\Resources\CommandeAchats\CommandeAchatResource;
use App\Filament\Support\Operation;
use App\Models\CommandeAchat;
use App\Models\CommandeAchatLigne;
use App\Models\CompteTresorerie;
use App\Models\Depot;
use App\Services\AchatService;
use App\Services\TresorerieService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Fieldset;
use Filament\Support\Icons\Heroicon;
use InvalidArgumentException;
use RuntimeException;

/** @property CommandeAchat $record */
class ViewCommandeAchat extends ViewRecord
{
    protected static string $resource = CommandeAchatResource::class;

    public function getTitle(): string
    {
        return 'Commande '.$this->record->numero;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('bon')
                ->label('Bon de commande')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn () => route('documents.bon-commande', $this->record))
                ->openUrlInNewTab(),
            Action::make('pdf')
                ->label('PDF')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->url(fn () => route('documents.bon-commande', [$this->record, 'pdf' => 1])),

            Action::make('commander')
                ->label('Passer la commande')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->visible(fn () => $this->record->statut === StatutCommandeAchat::Brouillon)
                ->requiresConfirmation()
                ->modalDescription('La commande est envoyée au fournisseur : les articles et le taux restent modifiables jusqu\'à la première réception.')
                ->action(fn (AchatService $service) => $this->executer(fn () => $service->passerCommande($this->record), 'Commande passée')),

            Action::make('payer')
                ->label('Payer le fournisseur')
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('warning')
                ->visible(fn () => auth()->user()->estAdmin()
                    && ! in_array($this->record->statut, [StatutCommandeAchat::Brouillon, StatutCommandeAchat::Annulee], true)
                    && $this->record->resteAPayer() > 0)
                ->modalDescription(fn () => 'Reste à payer pour les marchandises : '.Operation::kmf($this->record->resteAPayer())
                    .'. Les frais (fret, douane, transitaire) se saisissent en dépenses dans Trésorerie.')
                ->schema([
                    TextInput::make('montant')->label('Montant payé (KMF)')->numeric()->minValue(1)->required()
                        ->default(fn () => $this->record->resteAPayer()),
                    Select::make('compte_id')->label('Payé depuis')->options(fn () => CompteTresorerie::actifs()->pluck('nom', 'id'))
                        ->default(fn () => CompteTresorerie::pourMode(ModePaiement::Virement)->id)->required(),
                    DatePicker::make('date')->label('Date')->default(today())->maxDate(today())->required(),
                    TextInput::make('reference')->label('Référence (SWIFT, n° de virement…)')->maxLength(80),
                ])
                ->action(fn (array $data, TresorerieService $service) => $this->executer(fn () => $service->payerFournisseur(
                    $this->record, CompteTresorerie::findOrFail($data['compte_id']), (float) $data['montant'], auth()->user(), $data['date'], $data['reference'] ?? null,
                ), 'Paiement enregistré')),

            Action::make('receptionner')
                ->label('Réceptionner')
                ->icon(Heroicon::OutlinedArchiveBoxArrowDown)
                ->color('success')
                ->visible(fn () => $this->record->statut->peutRecevoir())
                ->modalHeading(fn () => 'Réception de la commande '.$this->record->numero)
                ->modalDescription(fn () => 'Coefficient d\'approche appliqué : × '.number_format($this->record->coefficientApproche(), 3, ',', ' ')
                    .'. Vérifiez les frais (douane, fret…) AVANT de réceptionner : ils sont figés à ce moment.')
                ->schema(fn () => [
                    Fieldset::make('Quantités reçues')
                        ->columns(1)
                        ->schema($this->record->lignes
                            ->filter(fn (CommandeAchatLigne $l) => $l->resteARecevoir() > 0)
                            ->map(fn (CommandeAchatLigne $l) => TextInput::make("quantites.{$l->id}")
                                ->label($l->produit->nom)
                                ->helperText('Reste à recevoir : '.rtrim(rtrim(number_format($l->resteARecevoir(), 3, ',', ' '), '0'), ',')
                                    .' — coût de revient : '.number_format((float) $l->prix_unitaire * (float) $this->record->taux_change * $this->record->coefficientApproche(), 0, ',', ' ').' KMF')
                                ->numeric()
                                ->minValue(0)
                                ->maxValue($l->resteARecevoir())
                                ->default($l->resteARecevoir()))
                            ->values()->all()),
                    Select::make('depot_id')
                        ->label('Dépôt')
                        ->options(fn () => Depot::where('actif', true)->orderByDesc('principal')->pluck('nom', 'id'))
                        ->default(fn () => Depot::where('code', 'RES')->value('id') ?? Depot::principal()?->id)
                        ->required(),
                    TextInput::make('reference_bl')->label('N° bon de livraison / connaissement'),
                    DatePicker::make('date')->label('Date de réception')->default(today())->required(),
                ])
                ->modalSubmitActionLabel('Valider la réception')
                ->action(function (array $data, AchatService $service) {
                    $reception = $this->executer(fn () => $service->receptionner(
                        $this->record, auth()->user(), Depot::findOrFail($data['depot_id']), $data['quantites'] ?? [],
                        $data['reference_bl'] ?? null, Carbon::parse($data['date']),
                    ));

                    if ($reception) {
                        Notification::make()->success()
                            ->title("Réception {$reception->numero} enregistrée")
                            ->body('Le stock et les prix d\'achat moyens ont été mis à jour.')
                            ->send();
                    }
                }),

            EditAction::make(),

            Action::make('annuler')
                ->label('Annuler')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->visible(fn () => in_array($this->record->statut, [StatutCommandeAchat::Brouillon, StatutCommandeAchat::Commandee]))
                ->requiresConfirmation()
                ->action(fn (AchatService $service) => $this->executer(fn () => $service->annuler($this->record) ?? true, 'Commande annulée')),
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

        // Recharge l'enregistrement (statut, montants, relations) pour l'affichage
        $this->record->refresh();

        return $resultat;
    }
}
