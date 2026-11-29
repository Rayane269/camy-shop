<?php

namespace App\Filament\Support;

use App\Services\MessageService;
use Closure;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/** Bouton « WhatsApp » : ouvre WhatsApp avec le message prérempli (et le note dans l'historique du client). */
class Whatsapp
{
    public static function action(string $modele, string $libelle = 'WhatsApp', ?Closure $visible = null, string $nom = ''): Action
    {
        return Action::make($nom ?: 'whatsapp_'.$modele)
            ->label($libelle)
            ->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->color('success')
            ->visible(fn (Model $record) => ($visible === null || $visible($record)) && app(MessageService::class)->url($modele, $record) !== null)
            ->url(fn (Model $record) => app(MessageService::class)->url($modele, $record))
            ->openUrlInNewTab();
    }
}
