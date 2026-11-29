<?php

use App\Http\Controllers\AfficheurController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\EtiquetteController;
use App\Http\Controllers\ImpressionController;
use App\Http\Controllers\MessageController;
use App\Http\Middleware\EspaceCaisse;
use App\Livewire\Auth\Connexion;
use App\Livewire\Caisse;
use App\Livewire\Compte\MotDePasse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
| Deux espaces :
|  - « / »      : espace caisse (caissiers, et admin/gérant quand ils vendent)
|  - « /admin » : back-office Filament (admin, gérant, magasinier…)
| Une seule page de connexion renvoie chacun vers son espace.
*/

Route::middleware('guest')->group(function () {
    Route::livewire('/connexion', Connexion::class)->name('login');
});

Route::livewire('/mot-de-passe', MotDePasse::class)->middleware('auth')->name('mot-de-passe');

Route::post('/deconnexion', function () {
    Auth::guard('web')->logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect()->route('login');
})->middleware('auth')->name('logout');

Route::middleware(['auth', EspaceCaisse::class])->group(function () {
    Route::livewire('/', Caisse\Accueil::class)->name('caisse.accueil');
    Route::livewire('/vente', Caisse\NouvelleVente::class)->name('caisse.vente');
    Route::livewire('/ventes', Caisse\MesVentes::class)->name('caisse.ventes');
    Route::livewire('/ventes/{vente}', Caisse\DetailVente::class)->name('caisse.ventes.show');
    Route::livewire('/commandes', Caisse\Commandes::class)->name('caisse.commandes');
    Route::livewire('/clients', Caisse\Clients::class)->name('caisse.clients');
    Route::livewire('/cloture', Caisse\Cloture::class)->name('caisse.cloture');
    Route::view('/affichage-client', 'caisse.affichage-client')->name('caisse.affichage');
    // Afficheur client branché sur le poste Debian (relais vers le service « peripheriques »)
    Route::post('/afficheur', AfficheurController::class)->middleware('throttle:240,1')->name('caisse.afficheur');
});

// Documents imprimables (caisse et back-office)
Route::get('/messages/whatsapp/{modele}/{type}/{id}', [MessageController::class, 'whatsapp'])
    ->middleware('auth')->whereNumber('id')->name('messages.whatsapp');

Route::middleware('auth')->prefix('impression')->group(function () {
    Route::get('ventes/{vente}/ticket', [ImpressionController::class, 'ticket'])->name('caisse.ticket');
    Route::get('acomptes/{acompte}/recu', [ImpressionController::class, 'recuAcompte'])->name('caisse.recu-acompte');
    Route::get('sessions/{session}/rapport', [ImpressionController::class, 'rapportSession'])->name('caisse.rapport');

    // Documents A4 du bureau (ajouter ?pdf=1 pour télécharger le PDF)
    Route::get('devis/{devis}', [DocumentController::class, 'devis'])->name('documents.devis');
    Route::get('factures/{vente}', [DocumentController::class, 'facture'])->name('documents.facture');
    Route::get('commandes-achat/{commande}', [DocumentController::class, 'bonCommande'])->name('documents.bon-commande');
    Route::get('rapport', [DocumentController::class, 'rapport'])->name('documents.rapport');
    Route::get('paies/{paie}', [DocumentController::class, 'fichePaie'])->name('documents.fiche-paie');
    Route::get('clients/{client}/releve', [DocumentController::class, 'releve'])->name('documents.releve');
    Route::get('listes/{liste}', [DocumentController::class, 'liste'])->name('documents.liste');

    // Planche d'étiquettes code-barre (articles sans code-barre, paquets, rayons)
    Route::get('etiquettes', EtiquetteController::class)->name('documents.etiquettes');
});
