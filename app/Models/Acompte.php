<?php

namespace App\Models;

use App\Enums\ModePaiement;
use App\Enums\TypeAcompte;
use App\Models\Concerns\AvecNumero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Mouvement du compte d'avance d'un client (versement, avoir, utilisation, remboursement). */
class Acompte extends Model
{
    use AvecNumero;

    public const PREFIXE_NUMERO = 'A';

    protected $fillable = [
        'numero', 'client_id', 'commande_client_id', 'vente_id', 'retour_id', 'session_caisse_id',
        'user_id', 'type', 'mode', 'montant', 'reference',
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeAcompte::class,
            'mode' => ModePaiement::class,
            'montant' => 'decimal:2',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function commande(): BelongsTo
    {
        return $this->belongsTo(CommandeClient::class, 'commande_client_id');
    }

    public function vente(): BelongsTo
    {
        return $this->belongsTo(Vente::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sessionCaisse(): BelongsTo
    {
        return $this->belongsTo(SessionCaisse::class);
    }
}
