<?php

namespace App\Filament\Pages;

use App\Services\Impression\ImpressionException;
use App\Services\Impression\ImprimanteTicket;
use App\Services\Peripheriques\PosteCaisse;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Imprimante de tickets, tiroir-caisse et afficheur client (poste Debian de la caisse) : état et essais. */
class Imprimante extends Page
{
    protected string $view = 'filament.pages.imprimante';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPrinter;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $title = 'Périphériques de caisse';

    protected static ?string $slug = 'peripheriques';

    /** Réponse de GET /sante du poste Debian (rafraîchie à la demande). */
    public ?array $sante = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->estAdmin() ?? false;
    }

    public function mount(PosteCaisse $poste): void
    {
        if ($poste->configure()) {
            $this->sante = $poste->sante();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('verifier')
                ->label('Vérifier le poste Debian')
                ->icon(Heroicon::OutlinedSignal)
                ->color('gray')
                ->visible(fn () => app(PosteCaisse::class)->configure())
                ->action(function (PosteCaisse $poste) {
                    $this->sante = $poste->sante();
                    $this->sante['ok']
                        ? Notification::make()->success()->title('Poste Debian joignable')->send()
                        : Notification::make()->danger()->title('Poste Debian injoignable')->body($this->sante['erreur'] ?? null)->persistent()->send();
                }),
            Action::make('test')
                ->label('Imprimer une page de test')
                ->icon(Heroicon::OutlinedPrinter)
                ->action(fn (ImprimanteTicket $i) => $this->essayer(fn () => $i->imprimerTest(), 'Page de test envoyée')),
            Action::make('tiroir')
                ->label('Ouvrir le tiroir-caisse')
                ->icon(Heroicon::OutlinedInboxArrowDown)
                ->color('gray')
                ->action(fn (ImprimanteTicket $i) => $this->essayer(fn () => $i->ouvrirTiroir(), 'Tiroir ouvert')),
            Action::make('afficheur')
                ->label('Essayer l\'afficheur client')
                ->icon(Heroicon::OutlinedTv)
                ->color('gray')
                ->visible(fn () => app(PosteCaisse::class)->configure())
                ->schema([
                    TextInput::make('ligne1')->label('Ligne 1')->maxLength(20)->default('LIBRAIRIE CAMY'),
                    TextInput::make('ligne2')->label('Ligne 2')->maxLength(20)->default('Bienvenue - Karibu'),
                ])
                ->action(function (array $data, PosteCaisse $poste) {
                    $r = $poste->afficherTexte((string) $data['ligne1'], (string) ($data['ligne2'] ?? ''));
                    $r['ok']
                        ? Notification::make()->success()->title('Texte envoyé à l\'afficheur')->send()
                        : Notification::make()->danger()->title('Afficheur')->body($r['erreur'] ?? 'Erreur')->persistent()->send();
                }),
        ];
    }

    private function essayer(callable $operation, string $succes): void
    {
        try {
            $operation();
            Notification::make()->success()->title($succes)->send();
        } catch (ImpressionException $e) {
            Notification::make()->danger()->title('Échec')->body($e->getMessage())->persistent()->send();
        }
    }
}
