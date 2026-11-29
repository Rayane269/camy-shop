<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TypeMouvement: string implements HasColor, HasLabel
{
    case Entree = 'entree';                 // réception fournisseur / stock initial
    case Vente = 'vente';
    case RetourClient = 'retour_client';
    case RetourFournisseur = 'retour_fournisseur';
    case TransfertSortie = 'transfert_sortie';
    case TransfertEntree = 'transfert_entree';
    case AjustementPlus = 'ajustement_plus';  // inventaire : surplus
    case AjustementMoins = 'ajustement_moins'; // inventaire : manquant, casse, perte

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(): string
    {
        return match ($this) {
            self::Entree => 'Entrée (réception)',
            self::Vente => 'Vente',
            self::RetourClient => 'Retour client',
            self::RetourFournisseur => 'Retour fournisseur',
            self::TransfertSortie => 'Transfert (sortie)',
            self::TransfertEntree => 'Transfert (entrée)',
            self::AjustementPlus => 'Ajustement +',
            self::AjustementMoins => 'Ajustement −',
        };
    }

    /** +1 si le mouvement augmente le stock, -1 s'il le diminue. */
    public function sens(): int
    {
        return match ($this) {
            self::Entree, self::RetourClient, self::TransfertEntree, self::AjustementPlus => 1,
            default => -1,
        };
    }

    /** Les entrées fournisseur recalculent le coût moyen pondéré (CUMP). */
    public function recalculeCump(): bool
    {
        return $this === self::Entree;
    }

    public function getColor(): string
    {
        return $this->sens() > 0 ? 'success' : 'danger';
    }

    /** Types saisissables à la main depuis le back-office. */
    public static function manuels(): array
    {
        return collect([self::Entree, self::AjustementPlus, self::AjustementMoins, self::RetourFournisseur])
            ->mapWithKeys(fn (self $t) => [$t->value => $t->label()])->all();
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $t) => [$t->value => $t->label()])->all();
    }
}
