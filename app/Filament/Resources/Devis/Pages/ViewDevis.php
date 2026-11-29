<?php

namespace App\Filament\Resources\Devis\Pages;

use App\Enums\ModePaiement;
use App\Enums\StatutDevis;
use App\Filament\Resources\Devis\DevisResource;
use App\Filament\Resources\Ventes\VenteResource;
use App\Filament\Support\Whatsapp;
use App\Models\Depot;
use App\Models\Devis;
use App\Models\SessionCaisse;
use App\Services\DevisService;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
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

/** @property Devis $record */
class ViewDevis extends ViewRecord
{
    protected static string $resource = DevisResource::class;

    public function getTitle(): string
    {
        return 'Devis '.$this->record->numero;
    }

    protected function getHeaderActions(): array
    {
        return [
            Whatsapp::action('devis', 'Envoyer (WhatsApp)'),
            Action::make('imprimer')
                ->label('Imprimer')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn () => route('documents.devis', $this->record))
                ->openUrlInNewTab(),
            Action::make('pdf')
                ->label('PDF')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->url(fn () => route('documents.devis', [$this->record, 'pdf' => 1])),

            Action::make('facturer')
                ->label('Convertir en facture')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('success')
                ->visible(fn () => in_array($this->record->statut, [StatutDevis::Brouillon, StatutDevis::Envoye, StatutDevis::Accepte]))
                ->modalHeading(fn () => 'Facturer la proforma '.$this->record->numero)
                ->modalDescription(fn () => 'Total : '.number_format((float) $this->record->total, 0, ',', ' ').' KMF. Les articles sortiront du stock du dépôt choisi.')
                ->schema([
                    Select::make('depot_id')
                        ->label('Dépôt de sortie des articles')
                        ->options(fn () => Depot::where('actif', true)->orderByDesc('principal')->pluck('nom', 'id'))
                        ->default(fn () => Depot::principal()?->id)
                        ->required(),
                    TextInput::make('reference_client')
                        ->label('N° du bon de commande du client')
                        ->helperText('Administrations, écoles : imprimé sur la facture')
                        ->default(fn () => $this->record->reference_client),
                    DatePicker::make('echeance')
                        ->label('Échéance de paiement')
                        ->default(fn () => today()->addDays((int) config('boutique.echeance_facture', 30)))
                        ->required(),
                    Fieldset::make('Acompte reçu (facultatif)')
                        ->columns(3)
                        ->schema([
                            Select::make('mode')->label('Moyen')->options(ModePaiement::class)->default(ModePaiement::Mvola)->live(),
                            TextInput::make('montant')->numeric()->minValue(0)->suffix('KMF'),
                            TextInput::make('reference')->label('Référence'),
                        ]),
                ])
                ->modalSubmitActionLabel('Créer la facture')
                ->action(function (array $data, DevisService $service) {
                    $acomptes = (float) ($data['montant'] ?? 0) > 0
                        ? [['mode' => $data['mode'] instanceof ModePaiement ? $data['mode']->value : $data['mode'], 'montant' => (float) $data['montant'], 'reference' => $data['reference'] ?? null]]
                        : [];

                    if (filled($data['reference_client'] ?? null)) {
                        $this->record->update(['reference_client' => trim($data['reference_client'])]);
                    }

                    try {
                        $vente = $service->convertirEnFacture(
                            $this->record, auth()->user(), Depot::findOrFail($data['depot_id']), $acomptes,
                            Carbon::parse($data['echeance']), SessionCaisse::ouvertePour(auth()->user()),
                        );
                    } catch (InvalidArgumentException|RuntimeException $e) {
                        Notification::make()->danger()->title('Facturation impossible')->body($e->getMessage())->persistent()->send();

                        return;
                    }

                    Notification::make()->success()->title("Facture {$vente->numero} créée")->send();
                    $this->redirect(VenteResource::getUrl('view', ['record' => $vente]));
                }),

            Action::make('voirFacture')
                ->label('Voir la facture')
                ->icon(Heroicon::OutlinedReceiptPercent)
                ->visible(fn () => $this->record->vente_id !== null)
                ->url(fn () => VenteResource::getUrl('view', ['record' => $this->record->vente_id])),

            EditAction::make()->visible(fn () => $this->record->statut->modifiable()),

            ActionGroup::make([
                $this->changerStatut(StatutDevis::Envoye, 'Marquer envoyé', Heroicon::OutlinedPaperAirplane),
                $this->changerStatut(StatutDevis::Accepte, 'Marquer accepté', Heroicon::OutlinedHandThumbUp),
                $this->changerStatut(StatutDevis::Refuse, 'Marquer refusé', Heroicon::OutlinedHandThumbDown),
                Action::make('dupliquer')
                    ->label('Dupliquer')
                    ->icon(Heroicon::OutlinedDocumentDuplicate)
                    ->requiresConfirmation()
                    ->action(function (DevisService $service) {
                        $copie = $service->dupliquer($this->record, auth()->user());
                        Notification::make()->success()->title("Proforma {$copie->numero} créée")->send();
                        $this->redirect(DevisResource::getUrl('edit', ['record' => $copie]));
                    }),
            ])->label('Plus')->button()->color('gray'),
        ];
    }

    private function changerStatut(StatutDevis $statut, string $label, Heroicon $icone): Action
    {
        return Action::make('statut_'.$statut->value)
            ->label($label)
            ->icon($icone)
            ->visible(fn () => $this->record->statut->modifiable() && $this->record->statut !== $statut)
            ->action(function () use ($statut) {
                $this->record->update(['statut' => $statut]);
                Notification::make()->success()->title('Proforma '.mb_strtolower($statut->label()))->send();
            });
    }
}
