<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StatutCommandeAchat: string implements HasColor, HasLabel
{
    case Brouillon = 'brouillon';
    case Commandee = 'commandee';
    case Partielle = 'partielle';
    case Recue = 'recue';
    case Annulee = 'annulee';

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Commandee => 'Commandée',
            self::Partielle => 'Reçue en partie',
            self::Recue => 'Reçue',
            self::Annulee => 'Annulée',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Brouillon => 'gray',
            self::Commandee => 'info',
            self::Partielle => 'warning',
            self::Recue => 'success',
            self::Annulee => 'danger',
        };
    }

    public function peutRecevoir(): bool
    {
        return in_array($this, [self::Commandee, self::Partielle]);
    }
}
