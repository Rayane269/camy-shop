<?php

namespace App\Http\Controllers;

use App\Models\SessionCaisse;
use App\Models\Vente;
use Illuminate\Contracts\View\View;

/** Documents imprimables depuis le navigateur (ticket 80 mm, rapport de clôture). */
class ImpressionController extends Controller
{
    public function ticket(Vente $vente): View
    {
        abort_unless(auth()->user()->peutEncaisser() || auth()->user()->estAdmin(), 403);

        $vente->load(['lignes', 'paiements', 'client', 'user', 'retours']);

        return view('impression.ticket', compact('vente'));
    }

    public function rapportSession(SessionCaisse $session): View
    {
        abort_unless(auth()->user()->estAdmin() || $session->user_id === auth()->id(), 403);

        return view('impression.rapport-session', $session->donneesRapport());
    }
}
