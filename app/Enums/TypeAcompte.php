<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TypeAcompte: string implements HasColor, HasLabel
{
    case Versement = 'versement';         // le client verse de l'argent à l'avance (entre en caisse)
    case Avoir = 'avoir';                 // retour d'article crédité sur son compte (pas d'argent rendu)
    case Utilisation = 'utilisation';     // le solde règle une vente
    case Remboursement = 'remboursement'; // on lui rend son avance (sort de la caisse)

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(): string
    {
        return match ($this) {
            self::Versement => 'Versement',
            self::Avoir => 'Avoir (retour)',
            self::Utilisation => 'Utilisé sur une vente',
            self::Remboursement => 'Remboursé',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Versement, self::Avoir => 'success',
            self::Utilisation => 'info',
            self::Remboursement => 'danger',
        };
    }

    /** Ces mouvements font entrer ou sortir de l'argent réel (caisse, mobile money…). */
    public function bougeDeLArgent(): bool
    {
        return in_array($this, [self::Versement, self::Remboursement], true);
    }
}
