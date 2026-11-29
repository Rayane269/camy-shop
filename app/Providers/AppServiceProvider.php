<?php

namespace App\Providers;

use App\Models\Acompte;
use App\Models\Paiement;
use App\Models\Retour;
use App\Models\SessionCaisse;
use App\Observers\TresorerieObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach ([Paiement::class, Retour::class, SessionCaisse::class, Acompte::class] as $modele) {
            $modele::observe(TresorerieObserver::class);
        }
    }
}
