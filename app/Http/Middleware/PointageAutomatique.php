<?php

namespace App\Http\Middleware;

use App\Services\PersonnelService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Première visite du jour d'un employé connecté = arrivée pointée (une fois par jour et par session). */
class PointageAutomatique
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $request->hasSession() && $request->session()->get('pointe_le') !== today()->toDateString()) {
            try {
                app(PersonnelService::class)->pointerArrivee($user);
            } catch (Throwable $e) {
                report($e);   // ne jamais bloquer le travail pour un pointage
            }
            $request->session()->put('pointe_le', today()->toDateString());
        }

        return $next($request);
    }
}
