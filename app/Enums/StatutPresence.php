<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StatutPresence: string implements HasColor, HasLabel
{
    case Present = 'present';
    case Retard = 'retard';
    case DemiJournee = 'demi_journee';
    case Absent = 'absent';
    case Conge = 'conge';
    case Malade = 'malade';

    public function getLabel(): string
    {
        return match ($this) {
            self::Present => 'Présent',
            self::Retard => 'En retard',
            self::DemiJournee => 'Demi-journée',
            self::Absent => 'Absent',
            self::Conge => 'Congé',
            self::Malade => 'Malade',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Present => 'success',
            self::Retard, self::DemiJournee => 'warning',
            self::Absent => 'danger',
            self::Conge, self::Malade => 'info',
        };
    }

    /** Jours retenus sur le salaire (absence non justifiée). Congé et maladie sont payés. */
    public function joursRetenus(): float
    {
        return match ($this) {
            self::Absent => 1.0,
            self::DemiJournee => 0.5,
            default => 0.0,
        };
    }
}
