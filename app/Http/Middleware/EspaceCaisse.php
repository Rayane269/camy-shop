<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Espace caisse : caissiers, gérants et administrateurs. Les autres vont au back-office. */
class EspaceCaisse
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user?->actif) {
            auth()->logout();

            return redirect()->route('login')->with('erreur', 'Compte désactivé.');
        }

        if (! $user->peutEncaisser()) {
            return redirect($user->urlAccueil());
        }

        return $next($request);
    }
}
