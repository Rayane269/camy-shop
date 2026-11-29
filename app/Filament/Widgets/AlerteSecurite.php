<?php

namespace App\Filament\Widgets;

use App\Models\User;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/** Rappel : changer les mots de passe d'installation (indispensable avant d'ouvrir l'accès internet). */
class AlerteSecurite extends Widget
{
    protected static ?int $sort = 0;

    protected static bool $isLazy = false; // alerte affichée immédiatement

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.alerte-securite';

    public static function canView(): bool
    {
        return auth()->user()?->estAdmin() && static::comptesParDefaut() !== [];
    }

    /** Comptes créés à l'installation qui ont encore leur mot de passe d'origine (vérification mise en cache). */
    public static function comptesParDefaut(): array
    {
        return Cache::remember('securite.comptes_par_defaut', 600, function () {
            $origine = [
                'admin@camy.km' => 'admin1234',
                'caisse@camy.km' => 'caisse1234',
            ];

            return User::whereIn('email', array_keys($origine))->where('actif', true)->get()
                ->filter(fn (User $u) => Hash::check($origine[$u->email], $u->password))
                ->pluck('email')->values()->all();
        });
    }
}
