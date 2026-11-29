<?php

namespace App\Filament\Pages;

use App\Services\Impression\ImpressionException;
use App\Services\Impression\ImprimanteTicket;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Réglages et test de l'imprimante de tickets Epson TM-T88III. */
class Imprimante extends Page
{
    protected string $view = 'filament.pages.imprimante';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPrinter;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $title = 'Imprimante de tickets';

    public static function canAccess(): bool
    {
        return auth()->user()?->estAdmin() ?? false;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('test')
                ->label('Imprimer une page de test')
                ->icon(Heroicon::OutlinedPrinter)
                ->action(fn (ImprimanteTicket $i) => $this->essayer(fn () => $i->imprimerTest(), 'Page de test envoyée')),
            Action::make('tiroir')
                ->label('Ouvrir le tiroir-caisse')
                ->icon(Heroicon::OutlinedInboxArrowDown)
                ->color('gray')
                ->action(fn (ImprimanteTicket $i) => $this->essayer(fn () => $i->ouvrirTiroir(), 'Tiroir ouvert')),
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
