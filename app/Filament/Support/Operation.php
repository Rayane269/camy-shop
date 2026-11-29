<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use InvalidArgumentException;
use RuntimeException;

/** Exécute une opération métier depuis une action Filament : message clair en cas de refus, fenêtre gardée ouverte. */
class Operation
{
    public static function executer(Action $action, callable $operation, ?string $succes = null): mixed
    {
        try {
            $resultat = $operation();
        } catch (InvalidArgumentException|RuntimeException $e) {
            Notification::make()->danger()->title('Opération refusée')->body($e->getMessage())->send();
            $action->halt();

            return null;
        }

        if ($succes) {
            Notification::make()->success()->title($succes)->send();
        }

        return $resultat;
    }

    public static function kmf($montant, bool $signe = false): string
    {
        $m = (float) $montant;

        return ($signe && $m > 0 ? '+' : '').number_format($m, 0, ',', ' ').' KMF';
    }
}
