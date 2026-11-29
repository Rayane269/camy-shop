<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class MessageEnvoye extends Model
{
    protected $table = 'messages_envoyes';

    protected $fillable = ['client_id', 'canal', 'modele', 'telephone', 'texte', 'sujet_type', 'sujet_id', 'user_id'];

    public const MODELES = [
        'merci' => 'Remerciement',
        'relance_facture' => 'Relance de facture',
        'relance_client' => 'Relance du compte',
        'devis' => 'Envoi de la proforma',
        'commande_prete' => 'Commande prête',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sujet(): MorphTo
    {
        return $this->morphTo();
    }

    public function libelleModele(): string
    {
        return self::MODELES[$this->modele] ?? $this->modele;
    }
}
