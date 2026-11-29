<?php

namespace App\Models;

use App\Models\Concerns\AvecNumero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reception extends Model
{
    use AvecNumero;

    public const PREFIXE_NUMERO = 'RC';

    protected $fillable = [
        'numero', 'commande_achat_id', 'depot_id', 'user_id', 'date_reception', 'reference_bl', 'coefficient_approche', 'notes',
    ];

    protected function casts(): array
    {
        return ['date_reception' => 'date', 'coefficient_approche' => 'decimal:4'];
    }

    public function commande(): BelongsTo
    {
        return $this->belongsTo(CommandeAchat::class, 'commande_achat_id');
    }

    public function depot(): BelongsTo
    {
        return $this->belongsTo(Depot::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(ReceptionLigne::class);
    }
}
