<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Depot extends Model
{
    protected $fillable = ['nom', 'code', 'adresse', 'principal', 'actif'];

    protected function casts(): array
    {
        return ['principal' => 'boolean', 'actif' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Un seul dépôt principal à la fois
        static::saved(function (Depot $depot) {
            if ($depot->principal) {
                static::whereKeyNot($depot->id)->where('principal', true)->update(['principal' => false]);
            }
        });
    }

    public static function principal(): ?self
    {
        return static::where('principal', true)->first() ?? static::where('actif', true)->first();
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class);
    }
}
