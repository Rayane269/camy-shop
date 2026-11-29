<?php

namespace App\Models;

use App\Enums\StatutDevis;
use App\Models\Concerns\AvecNumero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Devis extends Model
{
    use AvecNumero;

    public const PREFIXE_NUMERO = 'D';

    protected $table = 'devis';

    protected $fillable = [
        'numero', 'client_id', 'user_id', 'objet', 'reference_client', 'statut', 'date_devis', 'valable_jusqu_au',
        'sous_total', 'remise', 'total', 'conditions', 'vente_id',
    ];

    protected function casts(): array
    {
        return [
            'statut' => StatutDevis::class,
            'date_devis' => 'date',
            'valable_jusqu_au' => 'date',
            'sous_total' => 'decimal:2',
            'remise' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vente(): BelongsTo
    {
        return $this->belongsTo(Vente::class);
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(DevisLigne::class)->orderBy('ordre')->orderBy('id');
    }

    /** Recalcule les totaux à partir des lignes (appelé après chaque enregistrement). */
    public function recalculer(): void
    {
        $sousTotal = 0;
        foreach ($this->lignes()->get() as $ligne) {
            $total = round((float) $ligne->quantite * (float) $ligne->prix_unitaire);
            if ((float) $ligne->total !== (float) $total) {
                $ligne->updateQuietly(['total' => $total]);
            }
            $sousTotal += $total;
        }

        $remise = min((float) $this->remise, $sousTotal);
        $this->updateQuietly(['sous_total' => $sousTotal, 'remise' => $remise, 'total' => $sousTotal - $remise]);
    }

    public function estExpire(): bool
    {
        return in_array($this->statut, [StatutDevis::Brouillon, StatutDevis::Envoye])
            && $this->valable_jusqu_au?->isPast() && ! $this->valable_jusqu_au->isToday();
    }
}
