<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Nature d'une entrée ou sortie d'argent. */
enum CategorieOperation: string implements HasColor, HasLabel
{
    // Automatiques
    case Encaissement = 'encaissement';           // paiement d'un client
    case Remboursement = 'remboursement';         // argent rendu lors d'un retour
    case EcartCaisse = 'ecart_caisse';            // différence constatée à la clôture
    case AchatFournisseur = 'achat_fournisseur';  // règlement d'une commande d'achat
    case Transfert = 'transfert';                 // d'un compte à un autre (dépôt en banque…)
    case Apport = 'apport';                       // argent apporté par le patron
    case Retrait = 'retrait';                     // argent pris par le patron

    // Dépenses (charges)
    case Loyer = 'loyer';
    case ElectriciteEau = 'electricite_eau';
    case Salaires = 'salaires';
    case Transport = 'transport';
    case DouaneTransit = 'douane_transit';
    case ImpotsTaxes = 'impots_taxes';
    case TelephoneInternet = 'telephone_internet';
    case Fournitures = 'fournitures';
    case Entretien = 'entretien';
    case Publicite = 'publicite';
    case FraisBancaires = 'frais_bancaires';
    case Divers = 'divers';

    public function getLabel(): string
    {
        return match ($this) {
            self::Encaissement => 'Encaissement client',
            self::Remboursement => 'Remboursement client',
            self::EcartCaisse => 'Écart de caisse',
            self::AchatFournisseur => 'Paiement fournisseur',
            self::Transfert => 'Transfert entre comptes',
            self::Apport => 'Apport du patron',
            self::Retrait => 'Retrait du patron',
            self::Loyer => 'Loyer',
            self::ElectriciteEau => 'Électricité / eau',
            self::Salaires => 'Salaires et primes',
            self::Transport => 'Transport / carburant',
            self::DouaneTransit => 'Douane / transit',
            self::ImpotsTaxes => 'Impôts et taxes',
            self::TelephoneInternet => 'Téléphone / internet',
            self::Fournitures => 'Fournitures (bureau, emballages)',
            self::Entretien => 'Entretien / réparations',
            self::Publicite => 'Publicité',
            self::FraisBancaires => 'Frais bancaires / mobile money',
            self::Divers => 'Divers',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Encaissement, self::Apport => 'success',
            self::Transfert => 'gray',
            self::EcartCaisse => 'danger',
            self::AchatFournisseur => 'info',
            default => 'warning',
        };
    }

    /** Charge de fonctionnement (compte dans le résultat). */
    public function estDepense(): bool
    {
        return ! in_array($this, [self::Encaissement, self::Remboursement, self::EcartCaisse, self::AchatFournisseur,
            self::Transfert, self::Apport, self::Retrait], true);
    }

    /** @return array<string, string> */
    public static function depenses(): array
    {
        return collect(self::cases())->filter->estDepense()->mapWithKeys(fn (self $c) => [$c->value => $c->getLabel()])->all();
    }

    /** Petites dépenses payées au comptoir, depuis le tiroir. */
    public static function sortiesDeCaisse(): array
    {
        return collect([self::Transport, self::Fournitures, self::Entretien, self::Divers, self::Salaires])
            ->mapWithKeys(fn (self $c) => [$c->value => $c->getLabel()])->all();
    }
}
