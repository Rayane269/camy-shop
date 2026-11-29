<?php

namespace App\Models;

use App\Enums\ModePaiement;
use App\Enums\TypeAcompte;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SessionCaisse extends Model
{
    protected $table = 'sessions_caisse';

    protected $fillable = [
        'user_id', 'depot_id', 'ouverte_le', 'fermee_le', 'fond_initial',
        'especes_attendues', 'especes_comptees', 'ecart', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'ouverte_le' => 'datetime',
            'fermee_le' => 'datetime',
            'fond_initial' => 'decimal:2',
            'especes_attendues' => 'decimal:2',
            'especes_comptees' => 'decimal:2',
            'ecart' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function depot(): BelongsTo
    {
        return $this->belongsTo(Depot::class);
    }

    public function ventes(): HasMany
    {
        return $this->hasMany(Vente::class);
    }

    public function paiements(): HasMany
    {
        return $this->hasMany(Paiement::class);
    }

    public function retours(): HasMany
    {
        return $this->hasMany(Retour::class);
    }

    /** Acomptes versés / remboursés pendant la session (l'utilisation d'un acompte ne touche pas au tiroir). */
    public function acomptes(): HasMany
    {
        return $this->hasMany(Acompte::class)->whereIn('type', [TypeAcompte::Versement, TypeAcompte::Remboursement]);
    }

    /** Acomptes par mode, en net (versements − remboursements). */
    public function acomptesParMode(): array
    {
        return $this->acomptes()
            ->selectRaw('mode, SUM(montant) as total')
            ->groupBy('mode')
            ->pluck('total', 'mode')
            ->map(fn ($v) => (float) $v)
            ->all();
    }

    public function scopeOuvertes(Builder $query): Builder
    {
        return $query->whereNull('fermee_le');
    }

    public function estOuverte(): bool
    {
        return $this->fermee_le === null;
    }

    public static function ouvertePour(User $user): ?self
    {
        return static::ouvertes()->where('user_id', $user->id)->latest('id')->first();
    }

    /** Encaissements de la session par mode de paiement : ['especes' => 125000, ...] */
    public function totauxParMode(): array
    {
        return $this->paiements()
            ->selectRaw('mode, SUM(montant) as total')
            ->groupBy('mode')
            ->pluck('total', 'mode')
            ->map(fn ($v) => (float) $v)
            ->all();
    }

    /** Remboursements de la session par mode. */
    public function remboursementsParMode(): array
    {
        return $this->retours()
            ->whereNotNull('mode_remboursement')
            ->selectRaw('mode_remboursement as mode, SUM(montant_rembourse) as total')
            ->groupBy('mode_remboursement')
            ->pluck('total', 'mode')
            ->map(fn ($v) => (float) $v)
            ->all();
    }

    /** Espèces qui devraient se trouver dans le tiroir. */
    public function especesAttendues(): float
    {
        $esp = ModePaiement::Especes->value;

        return round((float) $this->fond_initial
            + ($this->totauxParMode()[$esp] ?? 0)
            - ($this->remboursementsParMode()[$esp] ?? 0)
            + ($this->acomptesParMode()[$esp] ?? 0)
            - $this->totalSorties(), 2);
    }

    /** Petites dépenses payées avec l'argent du tiroir pendant la session. */
    public function sorties(): HasMany
    {
        return $this->hasMany(OperationTresorerie::class)->whereNull('source_type');
    }

    public function totalSorties(): float
    {
        return round(-(float) $this->sorties()->sum('montant'), 2);
    }

    /** Données du rapport de clôture (impression et email). */
    public function donneesRapport(): array
    {
        $this->loadMissing(['user', 'depot']);

        return [
            'session' => $this,
            'ventes' => $this->ventes()->with('client')->orderBy('id')->get(),
            'encaissements' => $this->totauxParMode(),
            'remboursements' => $this->remboursementsParMode(),
            'retours' => $this->retours()->with('vente')->get(),
            'sorties' => $this->sorties()->orderBy('id')->get(),
            'acomptes' => $this->acomptes()->with(['client', 'commande'])->orderBy('id')->get(),
        ];
    }
}
