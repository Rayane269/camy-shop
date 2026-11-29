<?php

namespace App\Models;

use App\Enums\Ile;
use App\Enums\TypeClient;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use SoftDeletes;

    /** Client générique utilisé pour les ventes rapides au comptoir. */
    public const COMPTOIR = 'Client comptoir';

    protected $fillable = [
        'type', 'nom', 'telephone', 'email', 'ile', 'localite', 'adresse', 'nif', 'contact', 'plafond_credit', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeClient::class,
            'ile' => Ile::class,
            'plafond_credit' => 'decimal:2',
        ];
    }

    public static function comptoir(): self
    {
        return static::firstOrCreate(['nom' => self::COMPTOIR], ['type' => TypeClient::Particulier]);
    }

    public function ventes(): HasMany
    {
        return $this->hasMany(Vente::class);
    }

    public function estComptoir(): bool
    {
        return $this->nom === self::COMPTOIR;
    }

    /** Total des sommes que le client doit encore (ventes à crédit). */
    public function encoursCredit(): float
    {
        return round((float) $this->ventes()
            ->selectRaw('COALESCE(SUM((total - total_retourne) - (montant_paye - montant_rembourse)), 0) as encours')
            ->whereRaw('(total - total_retourne) - (montant_paye - montant_rembourse) > 0.009')
            ->value('encours'), 2);
    }

    /** Écoles et revendeurs : prix gros sur tous les articles. */
    public function aTarifGros(): bool
    {
        return (bool) $this->type?->tarifGros();
    }

    /**
     * Prix unitaire à appliquer à ce client : prix gros pour les écoles et revendeurs,
     * ou pour tout le monde à partir de la quantité de gros du produit ; sinon prix détail.
     * Pour un conditionnement (paquet, rame, carton), c'est le prix du conditionnement.
     */
    public function prixPour(Produit $produit, float $quantite = 1, ?Conditionnement $conditionnement = null): float
    {
        if ($conditionnement) {
            return $conditionnement->prix($this->aTarifGros());
        }

        return $produit->prixUnitaire($quantite, $this->aTarifGros());
    }

    public function acomptes(): HasMany
    {
        return $this->hasMany(Acompte::class)->orderBy('id');
    }

    public function commandes(): HasMany
    {
        return $this->hasMany(CommandeClient::class);
    }

    /** Ce que la librairie doit au client : acomptes versés et avoirs non encore utilisés. */
    public function soldeAcompte(): float
    {
        return round((float) $this->acomptes()->sum('montant'), 2);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(MessageEnvoye::class);
    }
}
