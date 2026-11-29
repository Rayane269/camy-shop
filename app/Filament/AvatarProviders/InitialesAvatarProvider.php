<?php

namespace App\Filament\AvatarProviders;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Avatar avec les initiales, généré localement (SVG).
 * Remplace le fournisseur par défaut de Filament qui appelle ui-avatars.com :
 * l'application doit fonctionner sans internet.
 */
class InitialesAvatarProvider implements AvatarProvider
{
    private const COULEURS = ['#d97706', '#0891b2', '#16a34a', '#7c3aed', '#dc2626', '#2563eb', '#db2777', '#475569'];

    public function get(Model $record): string
    {
        $nom = trim(Filament::getNameForDefaultAvatar($record)) ?: '?';

        $initiales = Str::of($nom)
            ->explode(' ')
            ->filter()
            ->take(2)
            ->map(fn (string $mot) => mb_strtoupper(mb_substr($mot, 0, 1)))
            ->join('');

        $couleur = self::COULEURS[crc32($nom) % count(self::COULEURS)];

        $svg = <<<SVG
            <svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 64 64">
              <rect width="64" height="64" fill="{$couleur}"/>
              <text x="50%" y="50%" dy=".35em" text-anchor="middle" fill="#fff"
                    font-family="Inter, Arial, sans-serif" font-size="26" font-weight="600">{$initiales}</text>
            </svg>
            SVG;

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
