<?php

namespace App\Livewire\Auth;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

/** Page de connexion unique : chacun est ensuite envoyé vers son espace (caisse ou back-office). */
#[Layout('layouts.invite')]
class Connexion extends Component
{
    #[Validate('required|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $seSouvenir = false;

    public function connecter()
    {
        $this->validate();

        // Deux limites : 5 essais par compte et par adresse IP, et 10 essais par compte toutes adresses confondues
        $cle = Str::lower($this->email).'|'.request()->ip();
        $cleCompte = 'compte|'.Str::lower($this->email);
        foreach ([[$cle, 5], [$cleCompte, 10]] as [$k, $max]) {
            if (RateLimiter::tooManyAttempts($k, $max)) {
                throw ValidationException::withMessages([
                    'email' => 'Trop de tentatives. Réessayez dans '.ceil(RateLimiter::availableIn($k) / 60).' minute(s).',
                ]);
            }
        }

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password, 'actif' => true], $this->seSouvenir)) {
            RateLimiter::hit($cle, 60);
            RateLimiter::hit($cleCompte, 900);
            throw ValidationException::withMessages(['email' => 'Email ou mot de passe incorrect.']);
        }

        RateLimiter::clear($cle);
        RateLimiter::clear($cleCompte);

        session()->regenerate();

        return redirect()->intended(Auth::user()->urlAccueil());
    }

    public function render()
    {
        return view('livewire.auth.connexion');
    }
}
