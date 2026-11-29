<?php

namespace App\Models;

use App\Enums\Role;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

class User extends Authenticatable implements FilamentUser
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role', 'telephone', 'actif'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'actif' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (User $user) {
            if ($user->wasChanged('password')) {
                Cache::forget('securite.comptes_par_defaut');
            }
        });
    }

    /** Back-office Filament (/admin) : les caissiers ont leur propre espace. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->actif && ! in_array($this->role, [Role::Caissier], true);
    }

    /** Mots de passe des comptes créés par l'installation (à changer dès la mise en service). */
    public const MOTS_DE_PASSE_PAR_DEFAUT = ['admin1234', 'caisse1234', 'password'];

    public function aMotDePasseParDefaut(): bool
    {
        foreach (self::MOTS_DE_PASSE_PAR_DEFAUT as $mdp) {
            if (Hash::check($mdp, $this->password)) {
                return true;
            }
        }

        return false;
    }

    /** Page d'arrivée après connexion. */
    public function urlAccueil(): string
    {
        return match ($this->role) {
            Role::Caissier => route('caisse.accueil'),
            default => url('/admin'),
        };
    }

    /** @param Role|Role[] $roles */
    public function aRole(Role|array $roles): bool
    {
        return in_array($this->role, is_array($roles) ? $roles : [$roles], true);
    }

    public function estAdmin(): bool
    {
        return $this->aRole([Role::Admin, Role::Gerant]);
    }

    /** Peut utiliser la caisse. */
    public function peutEncaisser(): bool
    {
        return $this->aRole([Role::Admin, Role::Gerant, Role::Caissier]);
    }

    /** Peut gérer le catalogue, les prix et le stock. */
    public function peutGererStock(): bool
    {
        return $this->aRole([Role::Admin, Role::Gerant, Role::Magasinier]);
    }

    /** Fiche du personnel (présences, salaire), si cet utilisateur est un employé. */
    public function employe(): HasOne
    {
        return $this->hasOne(Employe::class);
    }
}
