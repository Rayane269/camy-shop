<?php

namespace App\Filament\Resources\Ventes\Pages;

use App\Enums\ModePaiement;
use App\Filament\Resources\Ventes\VenteResource;
use App\Filament\Support\Whatsapp;
use App\Models\SessionCaisse;
use App\Models\Vente;
use App\Models\VenteLigne;
use App\Services\CaisseService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Fieldset;
use Filament\Support\Icons\Heroicon;
use InvalidArgumentException;
use RuntimeException;

class ViewVente extends ViewRecord
{
    protected static string $resource = VenteResource::class;

    public function getTitle(): string
    {
        return 'Vente '.$this->record->numero;
    }

    private function sessionOuverte(): ?SessionCaisse
    {
        return SessionCaisse::ouvertePour(auth()->user());
    }

    protected function getHeaderActions(): array
    {
        return [
            Whatsapp::action('relance_facture', 'Relancer (WhatsApp)', fn (Vente $record) => $record->resteDu() > 0 && auth()->user()->estAdmin()),
            Whatsapp::action('merci', 'Remercier (WhatsApp)', fn (Vente $record) => $record->resteDu() <= 0),
            Action::make('facture')
                ->label('Facture A4')
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('gray')
                ->url(fn () => route('documents.facture', $this->record))
                ->openUrlInNewTab(),
            Action::make('pdf')
                ->label('PDF')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->url(fn () => route('documents.facture', [$this->record, 'pdf' => 1])),
            Action::make('ticket')
                ->label('Ticket')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->url(fn () => route('caisse.ticket', $this->record))
                ->openUrlInNewTab(),

            // Règlement d'une vente à crédit
            Action::make('encaisser')
                ->label('Encaisser')
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('success')
                ->visible(fn () => $this->record->resteDu() > 0)
                // Virement, chèque, mobile money : au bureau. Espèces : il faut une caisse ouverte (vérifié par le service).
                ->modalDescription(fn () => 'Reste dû : '.number_format($this->record->resteDu(), 0, ',', ' ').' KMF.'
                    .($this->sessionOuverte() ? '' : ' Sans caisse ouverte, seuls virement, chèque, carte et mobile money sont possibles.'))
                ->schema([
                    Select::make('mode')->label('Moyen de paiement')->options(ModePaiement::class)->default(fn () => $this->sessionOuverte() ? ModePaiement::Especes : ModePaiement::Virement)->required(),
                    TextInput::make('montant')->numeric()->required()->minValue(1)
                        ->default(fn () => $this->record->resteDu())
                        ->maxValue(fn () => $this->record->resteDu())
                        ->suffix('KMF'),
                    TextInput::make('reference')->label('Référence (mobile money, chèque…)'),
                ])
                ->action(function (array $data, CaisseService $caisse) {
                    $this->executer(fn () => $caisse->encaisser(
                        $this->record, $this->sessionOuverte(), auth()->user(),
                        $data['mode'] instanceof ModePaiement ? $data['mode'] : ModePaiement::from($data['mode']),
                        (float) $data['montant'], $data['reference'] ?? null,
                    ), 'Paiement enregistré');
                }),

            Action::make('retour')
                ->label('Retour client')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('warning')
                ->visible(fn () => $this->record->lignes->contains(fn (VenteLigne $l) => $l->quantiteRetournable() > 0))
                ->modalHeading(fn () => 'Retour sur la vente '.$this->record->numero)
                ->modalDescription('Indiquez les quantités rendues. Si le client a déjà payé, il sera remboursé depuis votre caisse.')
                ->schema(fn () => [
                    Fieldset::make('Articles rendus')
                        ->columns(1)
                        ->schema($this->record->lignes
                            ->filter(fn (VenteLigne $l) => $l->quantiteRetournable() > 0)
                            ->map(fn (VenteLigne $l) => TextInput::make("quantites.{$l->id}")
                                ->label($l->designation)
                                ->helperText('Retournable : '.rtrim(rtrim(number_format($l->quantiteRetournable(), 3, ',', ' '), '0'), ',')
                                    .' × '.number_format((float) $l->prix_unitaire, 0, ',', ' ').' KMF')
                                ->numeric()
                                ->minValue(0)
                                ->maxValue($l->quantiteRetournable())
                                ->default(0))
                            ->values()
                            ->all()),
                    TextInput::make('motif')->required()->placeholder('Défectueux, erreur de commande…'),
                    Toggle::make('remis_en_stock')
                        ->label('Remettre les articles en stock')
                        ->helperText('Désactiver si l\'article est défectueux (livre abîmé, à renvoyer au fournisseur)')
                        ->default(true),
                    Select::make('mode_remboursement')
                        ->label('Remboursement (si le client a payé)')
                        ->options(ModePaiement::class)
                        ->default(ModePaiement::Especes)
                        ->required(),
                ])
                ->action(function (array $data, CaisseService $caisse) {
                    $quantites = $data['quantites'] ?? [];
                    $retour = $this->executer(fn () => $caisse->retourner(
                        $this->record, $this->sessionOuverte(), auth()->user(),
                        $quantites, $data['motif'], (bool) $data['remis_en_stock'],
                        $data['mode_remboursement'] instanceof ModePaiement ? $data['mode_remboursement'] : ModePaiement::from($data['mode_remboursement']),
                    ));

                    if ($retour) {
                        Notification::make()->success()
                            ->title("Retour {$retour->numero} enregistré")
                            ->body((float) $retour->montant_rembourse > 0
                                ? 'À rembourser au client : '.number_format((float) $retour->montant_rembourse, 0, ',', ' ').' KMF'
                                : 'Aucun remboursement (montant déduit du reste dû).')
                            ->persistent()
                            ->send();
                    }
                }),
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
