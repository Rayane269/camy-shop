<?php

namespace App\Services;

use App\Models\Client;
use App\Models\CommandeClient;
use App\Models\Devis;
use App\Models\MessageEnvoye;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Messages WhatsApp aux clients : texte prérempli (config/messages.php), ouvert dans WhatsApp
 * (application ou WhatsApp Web) par un lien wa.me, et noté dans l'historique du client.
 */
class MessageService
{
    /** Type d'objet dans l'URL de suivi => modèle Eloquent. */
    public const SUJETS = [
        'vente' => Vente::class,
        'devis' => Devis::class,
        'commande' => CommandeClient::class,
        'client' => Client::class,
    ];

    /** Numéro au format international sans « + » (Comores : 7 chiffres → 269xxxxxxx). */
    public static function numero(?string $telephone): ?string
    {
        $chiffres = preg_replace('/\D/', '', (string) $telephone);
        if (str_starts_with($chiffres, '00')) {
            $chiffres = substr($chiffres, 2);
        }
        if (strlen($chiffres) === 7) {
            $chiffres = '269'.$chiffres;
        }

        return strlen($chiffres) >= 8 ? $chiffres : null;
    }

    /** Lien de l'application (journalise puis ouvre WhatsApp), ou null si pas de numéro. */
    public function url(string $modele, Model $sujet): ?string
    {
        if (! $this->preparer($modele, $sujet)['telephone']) {
            return null;
        }

        return route('messages.whatsapp', ['modele' => $modele, 'type' => array_search($sujet::class, self::SUJETS, true), 'id' => $sujet->getKey()]);
    }

    /** @return array{client: ?Client, telephone: ?string, texte: string} */
    public function preparer(string $modele, Model $sujet): array
    {
        if (! array_key_exists($modele, config('messages'))) {
            throw new CaisseException("Modèle de message inconnu : {$modele}");
        }
        $kmf = fn ($v) => number_format((float) $v, 0, ',', ' ').' KMF';
        $date = fn ($d) => $d ? Carbon::parse($d)->translatedFormat('l j F') : '';

        [$client, $telephone, $variables] = match (true) {
            $sujet instanceof Vente => [$sujet->client, $sujet->client?->telephone, [
                'numero' => $sujet->numero,
                'montant' => $kmf($sujet->netAPayer()),
                'reste' => $kmf($sujet->resteDu()),
                'date' => $sujet->created_at?->format('d/m/Y'),
                'echeance' => $sujet->date_echeance ? ' (échéance le '.$sujet->date_echeance->format('d/m/Y').')' : '',
            ]],
            $sujet instanceof Devis => [$sujet->client, $sujet->client?->telephone, [
                'numero' => $sujet->numero,
                'objet' => $sujet->objet ?: 'votre projet',
                'montant' => $kmf($sujet->total),
                'validite' => $sujet->valable_jusqu_au?->format('d/m/Y'),
            ]],
            $sujet instanceof CommandeClient => [$sujet->client, $sujet->client?->telephone, [
                'numero' => $sujet->numero,
                'montant' => $kmf($sujet->total),
                'acompte' => $kmf($sujet->acompteVerse()),
                'reste' => $kmf($sujet->resteAPayer()),
            ]],
            $sujet instanceof Client => [$sujet, $sujet->telephone, [
                'reste' => $kmf(Vente::where('client_id', $sujet->id)->aCredit()->get()->sum(fn (Vente $v) => $v->resteDu())),
            ]],
            default => throw new CaisseException('Objet non pris en charge.'),
        };

        $variables += [
            'client' => $client?->nom ?? '',
            'boutique' => config('boutique.nom'),
            'telephone' => config('boutique.telephone'),
        ];

        // Les plus longues d'abord (:echeance avant :e…)
        uksort($variables, fn ($a, $b) => strlen($b) <=> strlen($a));
        $texte = config("messages.{$modele}");
        foreach ($variables as $cle => $valeur) {
            $texte = str_replace(':'.$cle, (string) $valeur, $texte);
        }

        return ['client' => $client, 'telephone' => self::numero($telephone), 'texte' => preg_replace('/\s+/', ' ', trim($texte))];
    }

    /** Note le message dans l'historique et renvoie le lien WhatsApp. */
    public function envoyer(string $modele, Model $sujet, User $user): string
    {
        $m = $this->preparer($modele, $sujet);
        if (! $m['telephone']) {
            throw new CaisseException('Aucun numéro de téléphone valable pour ce client.');
        }

        MessageEnvoye::create([
            'client_id' => $m['client']?->id,
            'modele' => $modele,
            'telephone' => $m['telephone'],
            'texte' => $m['texte'],
            'sujet_type' => $sujet::class,
            'sujet_id' => $sujet->getKey(),
            'user_id' => $user->id,
        ]);

        return 'https://wa.me/'.$m['telephone'].'?text='.rawurlencode($m['texte']);
    }
}
