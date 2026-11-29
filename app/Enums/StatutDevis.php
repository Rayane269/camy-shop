<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StatutDevis: string implements HasColor, HasLabel
{
    case Brouillon = 'brouillon';
    case Envoye = 'envoye';
    case Accepte = 'accepte';
    case Refuse = 'refuse';
    case Facture = 'facture';

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Envoye => 'Envoyé',
            self::Accepte => 'Accepté',
            self::Refuse => 'Refusé',
            self::Facture => 'Facturé',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Brouillon => 'gray',
            self::Envoye => 'info',
            self::Accepte => 'warning',
            self::Refuse => 'danger',
            self::Facture => 'success',
        };
    }

    /** Un devis n'est plus modifiable une fois facturé. */
    public function modifiable(): bool
    {
        return $this !== self::Facture;
    }
}
