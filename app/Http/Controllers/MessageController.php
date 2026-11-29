<?php

namespace App\Http\Controllers;

use App\Services\CaisseException;
use App\Services\MessageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MessageController extends Controller
{
    /** Ouvre WhatsApp avec le message prérempli, après l'avoir noté dans l'historique du client. */
    public function whatsapp(Request $request, MessageService $service, string $modele, string $type, int $id): RedirectResponse
    {
        $classe = MessageService::SUJETS[$type] ?? abort(404);
        $sujet = $classe::findOrFail($id);

        // Caisse : remerciement et commande prête ; tout le reste (relances, devis…) : bureau
        $user = $request->user();
        abort_unless($user->estAdmin() || in_array($modele, ['merci', 'commande_prete'], true), 403);

        try {
            return redirect()->away($service->envoyer($modele, $sujet, $user));
        } catch (CaisseException $e) {
            return back()->with('erreur', $e->getMessage());
        }
    }
}
