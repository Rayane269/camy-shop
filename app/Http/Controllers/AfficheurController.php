<?php

namespace App\Http\Controllers;

use App\Services\Peripheriques\PosteCaisse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Relais vers l'afficheur client du poste Debian : la page de vente envoie l'état du panier ici
 * (même origine, pas de clé dans le navigateur), le serveur le transmet au service « peripheriques ».
 */
class AfficheurController extends Controller
{
    public function __invoke(Request $request, PosteCaisse $poste): Response
    {
        $etat = $request->validate([
            'statut' => 'required|in:accueil,vente,merci',
            'lignes' => 'array|max:300',
            'lignes.*.nom' => 'nullable|string|max:255',
            'lignes.*.quantite' => 'nullable|numeric',
            'lignes.*.total' => 'nullable|numeric',
            'lignes.*.prix' => 'nullable|numeric',
            'total' => 'nullable|numeric',
            'rendu' => 'nullable|numeric',
            'verse' => 'nullable|numeric',
            'remise' => 'nullable|numeric',
            'derniere' => 'nullable|string|max:255',
        ]);

        $poste->afficher($etat);

        return response()->noContent();
    }
}
