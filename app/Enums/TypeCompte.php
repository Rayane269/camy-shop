<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum TypeCompte: string implements HasLabel
{
    case Especes = 'especes';
    case Banque = 'banque';
    case MobileMoney = 'mobile_money';

    public function getLabel(): string
    {
        return match ($this) {
            self::Especes => 'Espèces',
            self::Banque => 'Banque',
            self::MobileMoney => 'Mobile money',
        };
    }
}
