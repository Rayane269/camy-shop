<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ModePaiement: string implements HasColor, HasLabel
{
    case Especes = 'especes';
    case HuriMoney = 'huri_money';
    case Mvola = 'mvola';
    case Carte = 'carte';
    case Virement = 'virement';
    case Cheque = 'cheque';

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(): string
    {
        return match ($this) {
            self::Especes => 'Espèces',
            self::HuriMoney => 'Huri Money',
            self::Mvola => 'MVola',
            self::Carte => 'Carte bancaire',
            self::Virement => 'Virement',
            self::Cheque => 'Chèque',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Especes => 'success',
            self::HuriMoney, self::Mvola => 'warning',
            default => 'info',
        };
    }

    /** Une référence de transaction est utile pour tout sauf les espèces. */
    public function demandeReference(): bool
    {
        return $this !== self::Especes;
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $m) => [$m->value => $m->label()])->all();
    }
}
