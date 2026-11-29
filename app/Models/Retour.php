<?php

namespace App\Models;

use App\Enums\ModePaiement;
use App\Models\Concerns\AvecNumero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Retour extends Model
{
    use AvecNumero;

    public const PREFIXE_NUMERO = 'R';

    protected $fillable = [
        'numero', 'vente_id', 'session_caisse_id', 'user_id', 'total',
        'montant_rembourse', 'mode_remboursement', 'remis_en_stock', 'motif',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'montant_rembourse' => 'decimal:2',
            'mode_remboursement' => ModePaiement::class,
            'remis_en_stock' => 'boolean',
        ];
    }

    public function vente(): BelongsTo
    {
        return $this->belongsTo(Vente::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(RetourLigne::class);
    }
}
