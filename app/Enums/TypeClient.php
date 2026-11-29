<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TypeClient: string implements HasColor, HasLabel
{
    case Particulier = 'particulier';       // parents, élèves, étudiants
    case Ecole = 'ecole';                   // écoles privées, collèges, lycées, madrasas
    case Administration = 'administration'; // ministères, mairies, gouvernorats, établissements publics
    case Entreprise = 'entreprise';         // sociétés, ONG, projets, ambassades
    case Revendeur = 'revendeur';           // boutiques et librairies des villages / des autres îles

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(): string
    {
        return match ($this) {
            self::Particulier => 'Particulier',
            self::Ecole => 'École',
            self::Administration => 'Administration',
            self::Entreprise => 'Entreprise / ONG',
            self::Revendeur => 'Revendeur',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Particulier => 'gray',
            self::Ecole => 'info',
            self::Administration => 'danger',
            self::Entreprise => 'warning',
            self::Revendeur => 'success',
        };
    }

    /** Écoles et revendeurs achètent au prix gros sur tous les articles qui en ont un. */
    public function tarifGros(): bool
    {
        return in_array($this, [self::Ecole, self::Revendeur], true);
    }

    /** Clients qui paient sur facture (bon de commande, paiement à échéance) plutôt qu'au comptant. */
    public function surFacture(): bool
    {
        return $this !== self::Particulier;
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $t) => [$t->value => $t->label()])->all();
    }
}
