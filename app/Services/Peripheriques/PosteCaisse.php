<?php

namespace App\Services\Peripheriques;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Le poste Debian de la caisse (service « peripheriques/ », Flask) : afficheur client et état des appareils.
 * L'impression des tickets passe par ImprimanteTicket (mode « debian »).
 */
class PosteCaisse
{
    public function configure(): bool
    {
        return filled(config('peripheriques.url'));
    }

    public function afficheurActif(): bool
    {
        return config('peripheriques.afficheur') === 'debian' && $this->configure();
    }

    /**
     * Envoie l'état de la caisse à l'afficheur client (dernier article, total, monnaie…).
     * Ne bloque jamais la vente : délai court et erreurs seulement journalisées.
     */
    public function afficher(array $etat): bool
    {
        if (! $this->afficheurActif()) {
            return false;
        }

        try {
            return $this->requete(1.5)->post('/afficher', $etat)->successful();
        } catch (Throwable $e) {
            Log::warning('Afficheur client injoignable : '.$e->getMessage());

            return false;
        }
    }

    /** Deux lignes de texte libres (page d'administration : essai). */
    public function afficherTexte(string $ligne1, string $ligne2 = ''): array
    {
        return $this->appeler(fn () => $this->requete(3)->post('/afficher', ['ligne1' => $ligne1, 'ligne2' => $ligne2]));
    }

    /** État de l'imprimante et de l'afficheur vu par le poste Debian. */
    public function sante(): array
    {
        return $this->appeler(fn () => $this->requete(3)->get('/sante'));
    }

    private function appeler(callable $requete): array
    {
        if (! $this->configure()) {
            return ['ok' => false, 'erreur' => 'PERIPHERIQUES_URL n\'est pas réglé dans le .env du serveur.'];
        }
        try {
            $r = $requete();

            return ($r->json() ?? []) + ['ok' => $r->successful(), 'erreur' => $r->successful() ? null : 'HTTP '.$r->status()];
        } catch (Throwable $e) {
            return ['ok' => false, 'erreur' => 'Poste Debian injoignable ('.config('peripheriques.url').') : '.$e->getMessage()];
        }
    }

    private function requete(float $delai): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('peripheriques.url'), '/'))
            ->withHeaders(['X-Cle' => (string) config('peripheriques.cle')])
            ->acceptJson()
            ->connectTimeout(min(1, $delai))
            ->timeout($delai);
    }
}
