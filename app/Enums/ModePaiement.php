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
    case Acompte = 'acompte'; // solde d'acompte ou d'avoir du client : aucun argent n'entre ce jour-là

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
            self::Acompte => 'Acompte / avoir',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Especes => 'success',
            self::HuriMoney, self::Mvola => 'warning',
            self::Acompte => 'gray',
            default => 'info',
        };
    }

    /** Une référence de transaction est utile pour tout sauf les espèces (et l'acompte, déjà tracé). */
    public function demandeReference(): bool
    {
        return ! in_array($this, [self::Especes, self::Acompte], true);
    }

    /** Vrai argent qui entre ou sort (tout sauf l'utilisation d'un acompte / avoir). */
    public function estArgent(): bool
    {
        return $this !== self::Acompte;
    }

    /** Moyens de paiement « argent » : versements d'acompte, comptes de trésorerie… */
    public static function argent(): array
    {
        return collect(self::cases())->filter->estArgent()->mapWithKeys(fn (self $m) => [$m->value => $m->label()])->all();
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $m) => [$m->value => $m->label()])->all();
    }
}
