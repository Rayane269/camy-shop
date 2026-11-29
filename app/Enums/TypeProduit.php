<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/** Les trois grandes familles de la librairie. */
enum TypeProduit: string implements HasColor, HasIcon, HasLabel
{
    case Fourniture = 'fourniture';   // cahiers, stylos, cartables, ardoises…
    case Manuel = 'manuel';           // manuels scolaires, livres, dictionnaires, Coran…
    case Bureautique = 'bureautique'; // rames de papier, cartouches, classeurs, matériel de bureau

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(): string
    {
        return match ($this) {
            self::Fourniture => 'Fourniture scolaire',
            self::Manuel => 'Manuel / livre',
            self::Bureautique => 'Bureautique',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Fourniture => 'info',
            self::Manuel => 'success',
            self::Bureautique => 'warning',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Fourniture => 'heroicon-o-pencil',
            self::Manuel => 'heroicon-o-book-open',
            self::Bureautique => 'heroicon-o-printer',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $t) => [$t->value => $t->label()])->all();
    }
}
