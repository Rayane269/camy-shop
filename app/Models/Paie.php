<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Salaire d'un employé pour un mois : brouillon recalculable, puis payé (figé). */
class Paie extends Model
{
    protected $fillable = [
        'employe_id', 'mois', 'salaire_base', 'jours_absence', 'retenue_absences', 'primes', 'motif_primes',
        'avances', 'net', 'statut', 'payee_le', 'compte_id', 'operation_id', 'user_id',
    ];

    protected function casts(): array
    {
        return [
            'salaire_base' => 'decimal:2',
            'jours_absence' => 'decimal:1',
            'retenue_absences' => 'decimal:2',
            'primes' => 'decimal:2',
            'avances' => 'decimal:2',
            'net' => 'decimal:2',
            'payee_le' => 'date',
        ];
    }

    public function employe(): BelongsTo
    {
        return $this->belongsTo(Employe::class);
    }

    public function compte(): BelongsTo
    {
        return $this->belongsTo(CompteTresorerie::class, 'compte_id');
    }

    public function avancesDeduites(): HasMany
    {
        return $this->hasMany(Avance::class);
    }

    public function estPayee(): bool
    {
        return $this->statut === 'payee';
    }

    public function debutMois(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $this->mois.'-01')->startOfDay();
    }

    public function libelleMois(): string
    {
        return ucfirst($this->debutMois()->translatedFormat('F Y'));
    }
}
