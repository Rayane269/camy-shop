<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum Role: string implements HasColor, HasLabel
{
    case Admin = 'admin';
    case Gerant = 'gerant';
    case Caissier = 'caissier';
    case Magasinier = 'magasinier';

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::Gerant => 'Gérant',
            self::Caissier => 'Caissier',
            self::Magasinier => 'Magasinier',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Admin, self::Gerant => 'danger',
            self::Caissier => 'success',
            self::Magasinier => 'warning',
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $r) => [$r->value => $r->label()])->all();
    }
}
