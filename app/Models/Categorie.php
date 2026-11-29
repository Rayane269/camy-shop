<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Categorie extends Model
{
    protected $table = 'categories';

    protected $fillable = ['nom', 'parent_id'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Categorie::class, 'parent_id');
    }

    public function enfants(): HasMany
    {
        return $this->hasMany(Categorie::class, 'parent_id');
    }

    public function produits(): HasMany
    {
        return $this->hasMany(Produit::class);
    }

    /** « Écriture › Stylos » */
    public function getNomCompletAttribute(): string
    {
        return $this->parent ? $this->parent->nom.' › '.$this->nom : $this->nom;
    }
}
