<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum Unite: string implements HasLabel
{
    case Piece = 'piece';
    case Paquet = 'paquet';
    case Boite = 'boite';
    case Rame = 'rame';
    case Rouleau = 'rouleau';
    case Carton = 'carton';
    case Lot = 'lot';
    case Metre = 'metre';   // plastique couvre-livre, papier kraft au mètre

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(): string
    {
        return match ($this) {
            self::Piece => 'Pièce',
            self::Paquet => 'Paquet',
            self::Boite => 'Boîte',
            self::Rame => 'Rame',
            self::Rouleau => 'Rouleau',
            self::Carton => 'Carton',
            self::Lot => 'Lot',
            self::Metre => 'Mètre',
        };
    }

    /** Seul le mètre (plastique, papier en rouleau coupé à la demande) accepte des décimales. */
    public function decimale(): bool
    {
        return $this === self::Metre;
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $u) => [$u->value => $u->label()])->all();
    }
}
