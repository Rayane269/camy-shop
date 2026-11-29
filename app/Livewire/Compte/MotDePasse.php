<?php

namespace App\Livewire\Compte;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;

/** Changement de son propre mot de passe (caissiers ; l'admin a son profil Filament). */
class MotDePasse extends Component
{
    public string $actuel = '';

    public string $nouveau = '';

    public string $nouveau_confirmation = '';

    public bool $fait = false;

    public function enregistrer(): void
    {
        $user = Auth::user();

        $this->validate([
            'actuel' => ['required', 'current_password'],
            'nouveau' => ['required', 'confirmed', Password::min(8)->letters()->numbers(), 'different:actuel'],
        ], [
            'actuel.current_password' => 'Le mot de passe actuel est incorrect.',
            'nouveau.different' => 'Choisissez un mot de passe différent de l\'actuel.',
        ], ['actuel' => 'mot de passe actuel', 'nouveau' => 'nouveau mot de passe']);

        if (in_array($this->nouveau, User::MOTS_DE_PASSE_PAR_DEFAUT, true)) {
            $this->addError('nouveau', 'Ce mot de passe est trop connu, choisissez-en un autre.');

            return;
        }

        $user->update(['password' => Hash::make($this->nouveau)]);
        // Déconnecte les autres appareils (téléphone perdu, ancien poste…)
        Auth::logoutOtherDevices($this->nouveau);

        $this->reset(['actuel', 'nouveau', 'nouveau_confirmation']);
        $this->fait = true;
    }

    public function render()
    {
        return view('livewire.compte.mot-de-passe', ['retour' => Auth::user()->urlAccueil()])
            ->layout('layouts.caisse')
            ->title('Mon mot de passe');
    }
}
