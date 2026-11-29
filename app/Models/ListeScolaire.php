<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Liste de fournitures et manuels d'une classe, pour une école et une année scolaire. */
class ListeScolaire extends Model
{
    /** Niveaux du système éducatif comorien (préscolaire, primaire, collège, lycée). */
    public const NIVEAUX = [
        'Maternelle', 'CP', 'CE1', 'CE2', 'CM1', 'CM2',
        '6e', '5e', '4e', '3e',
        '2nde', '1re A', '1re C', '1re D', 'Tle A', 'Tle C', 'Tle D', 'Tle G',
        'Université',
    ];
}
