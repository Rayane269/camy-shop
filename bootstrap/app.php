<?php

use App\Http\Middleware\CaissierHorsAdmin;
use App\Http\Middleware\EnTetesSecurite;
use App\Http\Middleware\PointageAutomatique;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\Middleware\AuthenticateSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Le serveur n'est joignable que par le réseau local de la librairie.
        $middleware->trustProxies(at: '*');
        $middleware->append(EnTetesSecurite::class);
        $middleware->web(append: [
            AuthenticateSession::class, // « déconnecter mes autres appareils »
            PointageAutomatique::class,
        ]);

        // Une seule page de connexion (/connexion) pour les deux espaces
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => auth()->user()?->urlAccueil() ?? '/');

        // Le caissier qui tape /admin doit être redirigé AVANT le contrôle d'accès de Filament (qui renverrait 403)
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: CaissierHorsAdmin::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
