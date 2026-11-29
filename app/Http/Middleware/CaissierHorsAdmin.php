<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Un caissier qui tape /admin est renvoyé vers l'espace caisse au lieu d'une erreur 403. */
class CaissierHorsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && in_array($user->role, [Role::Caissier], true)) {
            return redirect($user->urlAccueil());
        }

        return $next($request);
    }
}
