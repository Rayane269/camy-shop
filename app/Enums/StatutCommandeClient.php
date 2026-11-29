<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StatutCommandeClient: string implements HasColor, HasLabel
{
    case EnCours = 'en_cours';   // en attente des livres / en préparation
    case Prete = 'prete';        // colis prêt : le client est prévenu
    case Livree = 'livree';
    case Annulee = 'annulee';

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(): string
    {
        return match ($this) {
            self::EnCours => 'En cours',
            self::Prete => 'Prête',
            self::Livree => 'Livrée',
            self::Annulee => 'Annulée',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::EnCours => 'warning',
            self::Prete => 'info',
            self::Livree => 'success',
            self::Annulee => 'gray',
        };
    }

    public function ouverte(): bool
    {
        return in_array($this, [self::EnCours, self::Prete], true);
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
