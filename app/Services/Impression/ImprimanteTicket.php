<?php

namespace App\Services\Impression;

use App\Enums\ModePaiement;
use App\Models\Acompte;
use App\Models\Vente;
use Illuminate\Support\Facades\Http;
use Mike42\Escpos\CapabilityProfile;
use Mike42\Escpos\EscposImage;
use Mike42\Escpos\PrintConnectors\CupsPrintConnector;
use Mike42\Escpos\PrintConnectors\DummyPrintConnector;
use Mike42\Escpos\PrintConnectors\FilePrintConnector;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;
use Mike42\Escpos\PrintConnectors\PrintConnector;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;
use Mike42\Escpos\Printer;
use Throwable;

/**
 * Impression directe sur l'imprimante thermique 80 mm (ESC/POS) : pas de fenêtre d'impression,
 * coupe automatique du papier et ouverture du tiroir-caisse branché sur l'imprimante.
 *
 * Chez Camy, l'imprimante est branchée sur le poste Debian de la caisse (/dev/lp0) : en mode « debian »,
 * le ticket est préparé ici puis envoyé au petit service « peripheriques » (Flask) qui l'écrit sur l'imprimante.
 */
class ImprimanteTicket
{
    public function estActive(): bool
    {
        return config('imprimante.mode', 'navigateur') !== 'navigateur';
    }

    // ================================================================ documents

    public function imprimerVente(Vente $vente, bool $ouvrirTiroir = false): void
    {
        $vente->loadMissing(['lignes', 'paiements', 'client', 'user']);
        $b = config('boutique');

        $this->imprimer(function (Printer $p) use ($vente, $b, $ouvrirTiroir) {
            $this->entete($p);

            $p->text("Ticket : {$vente->numero}\n");
            $p->text('Date   : '.$vente->created_at->format('d/m/Y H:i')."\n");
            $p->text("Caisse : {$vente->user->name}\n");
            if (! $vente->client->estComptoir()) {
                $p->text("Client : {$vente->client->nom}\n");
            }
            $this->separateur($p);

            foreach ($vente->lignes as $l) {
                $p->text($this->couper($l->designation)."\n");
                $p->text($this->ligne('  '.$this->qte($l->quantite).' x '.$this->kmf($l->prix_unitaire), $this->kmf($l->total)));
            }
            $this->separateur($p);

            // Nombre d'articles en grand : le client et le caissier recomptent le sac d'un coup d'œil
            $p->setJustification(Printer::JUSTIFY_CENTER);
            $p->selectPrintMode(Printer::MODE_DOUBLE_HEIGHT | Printer::MODE_DOUBLE_WIDTH | Printer::MODE_EMPHASIZED);
            $p->text($this->qte($vente->nombreArticles())." ARTICLE(S)\n");
            $p->selectPrintMode();
            $p->setJustification(Printer::JUSTIFY_LEFT);
            $this->separateur($p);

            if ((float) $vente->remise > 0) {
                $p->text($this->ligne('Sous-total', $this->kmf($vente->sous_total)));
                $p->text($this->ligne('Remise'.($vente->remise_pourcentage ? ' '.$this->qte($vente->remise_pourcentage).' %' : ''), '-'.$this->kmf($vente->remise)));
            }
            $p->selectPrintMode(Printer::MODE_DOUBLE_HEIGHT | Printer::MODE_EMPHASIZED);
            $p->text($this->ligne('NET A PAYER', $this->kmf($vente->total).' KMF'));
            $p->selectPrintMode();
            $this->separateur($p);

            $renduAffiche = false;
            foreach ($vente->paiements as $paiement) {
                $montant = (float) $paiement->montant;
                if ($paiement->mode === ModePaiement::Especes && ! $renduAffiche) {
                    $montant += (float) $vente->monnaie_rendue;
                    $renduAffiche = true;
                }
                $p->text($this->ligne($paiement->mode->label(), $this->kmf($montant)));
                if ($paiement->reference) {
                    $p->text('  Ref. '.$paiement->reference."\n");
                }
            }
            if ((float) $vente->monnaie_rendue > 0) {
                $p->text($this->ligne('Monnaie rendue', $this->kmf($vente->monnaie_rendue)));
            }
            if ($vente->resteDu() > 0) {
                $p->setEmphasis(true);
                $p->text($this->ligne('RESTE DU', $this->kmf($vente->resteDu()).' KMF'));
                $p->setEmphasis(false);
            }
            $this->separateur($p);

            // Code-barre du numéro : « Scanner retour » à la caisse
            $p->setJustification(Printer::JUSTIFY_CENTER);
            $p->setBarcodeHeight(60);
            $p->setBarcodeWidth(2);
            $p->barcode('{B'.$vente->numero, Printer::BARCODE_CODE128);
            $p->text($vente->numero."\n\n");
            $p->text($this->couper($b['pied_ticket'])."\n");
            if ($b['site']) {
                $p->text($b['site']."\n");
            }

            $p->feed(3);
            $p->cut();

            if ($ouvrirTiroir && config('imprimante.tiroir')) {
                $p->pulse();
            }
        });
    }

    /** Reçu d'acompte : réservation de manuels, colis de rentrée, avance. */
    public function imprimerAcompte(Acompte $acompte, bool $ouvrirTiroir = false): void
    {
        $acompte->loadMissing(['client', 'user', 'commande.lignes']);

        $this->imprimer(function (Printer $p) use ($acompte, $ouvrirTiroir) {
            $this->entete($p);
            $p->setJustification(Printer::JUSTIFY_CENTER);
            $p->selectPrintMode(Printer::MODE_DOUBLE_HEIGHT | Printer::MODE_EMPHASIZED);
            $p->text((float) $acompte->montant >= 0 ? "RECU D'ACOMPTE\n" : "REMBOURSEMENT D'ACOMPTE\n");
            $p->selectPrintMode();
            $p->text($acompte->numero."\n".$acompte->created_at->format('d/m/Y H:i')."\n");
            $p->setJustification(Printer::JUSTIFY_LEFT);
            $this->separateur($p);
            $p->text("Client : {$acompte->client->nom}\n");
            if ($acompte->client->telephone) {
                $p->text("Tel    : {$acompte->client->telephone}\n");
            }
            $p->text("Caisse : {$acompte->user->name}\n");

            if ($c = $acompte->commande) {
                $this->separateur($p);
                $p->text("Commande {$c->numero}\n");
                foreach ($c->lignes as $l) {
                    $p->text($this->couper($l->designation)."\n");
                    $p->text($this->ligne('  '.$this->qte($l->quantite).' x '.$this->kmf($l->prix_unitaire), $this->kmf($l->total)));
                }
                $p->text($this->ligne('Total commande', $this->kmf($c->total).' KMF'));
            }
            $this->separateur($p);

            $p->selectPrintMode(Printer::MODE_DOUBLE_HEIGHT | Printer::MODE_EMPHASIZED);
            $p->text($this->ligne((float) $acompte->montant >= 0 ? 'VERSE' : 'RENDU', $this->kmf(abs((float) $acompte->montant)).' KMF'));
            $p->selectPrintMode();
            $p->text($this->ligne('Mode', $acompte->mode?->label() ?? '—'));
            if ($acompte->reference) {
                $p->text('  Ref. '.$acompte->reference."\n");
            }
            if ($c) {
                $p->text($this->ligne('Total verse', $this->kmf($c->acompteVerse())));
                $p->setEmphasis(true);
                $p->text($this->ligne('RESTE A LA LIVRAISON', $this->kmf($c->resteAPayer()).' KMF'));
                $p->setEmphasis(false);
            }
            $p->text($this->ligne('Solde acompte client', $this->kmf($acompte->client->soldeAcompte())));
            $this->separateur($p);
            $p->setJustification(Printer::JUSTIFY_CENTER);
            if ($c) {
                $p->setBarcodeHeight(50);
                $p->barcode('{B'.$c->numero, Printer::BARCODE_CODE128);
                $p->text($c->numero."\n");
            }
            $p->text($this->couper('Presentez ce recu pour retirer votre commande.')."\n");
            $p->feed(3);
            $p->cut();

            if ($ouvrirTiroir && config('imprimante.tiroir')) {
                $p->pulse();
            }
        });
    }

    /** Page de test (admin › Imprimante). */
    public function imprimerTest(): void
    {
        $this->imprimer(function (Printer $p) {
            $this->entete($p);
            $p->text("Test d'impression\n");
            $p->text('Accents : é è à ç ô û ï — 1 250 000 KMF'."\n");
            $p->text(str_repeat('0123456789', 5)."\n");
            $p->text($this->ligne('Gauche', 'Droite'));
            $p->text(now()->format('d/m/Y H:i:s')."\n");
            $p->feed(3);
            $p->cut();
        });
    }

    public function ouvrirTiroir(): void
    {
        $this->imprimer(fn (Printer $p) => $p->pulse());
    }

    // ================================================================ mécanique

    private function imprimer(callable $contenu): void
    {
        if (! $this->estActive()) {
            throw new ImpressionException('Impression directe désactivée (IMPRIMANTE_MODE=navigateur).');
        }

        $printer = null;
        $dummy = config('imprimante.mode') === 'debian' ? new DummyPrintConnector : null;
        // escpos-php émet des avertissements PHP sans gravité en préparant les tables de caractères
        // (pages de code japonaises du profil) : Laravel les changerait en erreurs, on les ignore ici seulement.
        $niveau = error_reporting(error_reporting() & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
        try {
            $printer = new Printer($dummy ?? $this->connecteur(), CapabilityProfile::load(config('imprimante.profil', 'TM-T88III')));
            $contenu($printer);
            if ($dummy) {
                $this->envoyerAuPosteDebian($dummy->getData());
            }
        } catch (ImpressionException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new ImpressionException('Imprimante injoignable : '.$e->getMessage(), previous: $e);
        } finally {
            try {
                $printer?->close();
            } catch (Throwable) {
            }
            error_reporting($niveau);
        }
    }

    /** Envoie les octets ESC/POS au service « peripheriques » du poste Debian (POST /imprimer). */
    private function envoyerAuPosteDebian(string $octets): void
    {
        $url = rtrim((string) config('peripheriques.url'), '/');
        if ($url === '') {
            throw new ImpressionException('Adresse du poste Debian non configurée (PERIPHERIQUES_URL).');
        }

        try {
            $reponse = Http::withHeaders(['X-Cle' => (string) config('peripheriques.cle')])
                ->timeout(config('imprimante.delai', 5))
                ->withBody($octets, 'application/octet-stream')
                ->post($url.'/imprimer');
        } catch (Throwable $e) {
            throw new ImpressionException("Poste Debian injoignable ({$url}) : vérifiez qu'il est allumé et que le service « camy-peripheriques » tourne.", previous: $e);
        }

        if (! $reponse->successful()) {
            throw new ImpressionException('Le poste Debian a refusé l\'impression : '.($reponse->json('erreur') ?? 'HTTP '.$reponse->status()));
        }
    }

    private function connecteur(): PrintConnector
    {
        $adresse = (string) config('imprimante.adresse');
        if ($adresse === '' && config('imprimante.mode') === 'usb') {
            $adresse = '/dev/usb/lp0';   // TM-T88III en USB sous Linux
        }
        if ($adresse === '') {
            throw new ImpressionException('Adresse de l\'imprimante non configurée (IMPRIMANTE_ADRESSE).');
        }

        return match (config('imprimante.mode')) {
            'reseau' => new NetworkPrintConnector($adresse, config('imprimante.port', 9100), config('imprimante.delai', 5)),
            'usb', 'fichier' => new FilePrintConnector($this->verifierPeripherique($adresse)),
            'cups' => new CupsPrintConnector($adresse),
            'windows' => new WindowsPrintConnector($adresse),
            default => throw new ImpressionException('IMPRIMANTE_MODE inconnu : '.config('imprimante.mode')),
        };
    }

    /** Messages clairs pour les deux pannes USB courantes : imprimante non détectée, droits d'accès. */
    private function verifierPeripherique(string $chemin): string
    {
        if (str_starts_with($chemin, '/dev/')) {
            if (! file_exists($chemin)) {
                throw new ImpressionException("Imprimante USB introuvable ({$chemin}) : vérifiez qu'elle est allumée et branchée. "
                    .'Sur le serveur, « ls /dev/usb/ » doit afficher lp0 (sinon essayez /dev/ttyUSB0 pour un câble série-USB).');
            }
            if (! is_writable($chemin)) {
                throw new ImpressionException("Pas le droit d'écrire sur {$chemin} : sur le serveur, lancez "
                    .'« sudo usermod -aG lp $USER » (ou dialout pour /dev/ttyUSB0) puis fermez et rouvrez la session.');
            }
        }

        return $chemin;
    }

    private function entete(Printer $p): void
    {
        $b = config('boutique');
        $p->initialize();
        $p->setJustification(Printer::JUSTIFY_CENTER);

        if (config('imprimante.logo') && is_file($logo = public_path('images/logo-ticket.png'))) {
            try {
                $p->bitImage(EscposImage::load($logo, false));
            } catch (Throwable) {
                // logo facultatif
            }
        }

        $p->selectPrintMode(Printer::MODE_DOUBLE_WIDTH | Printer::MODE_EMPHASIZED);
        $p->text($b['nom']."\n");
        $p->selectPrintMode();
        $p->text($b['activite']."\n".$b['adresse']."\n".'Tel : '.$b['telephone']."\n");
        if ($b['nif']) {
            $p->text('NIF : '.$b['nif']."\n");
        }
        $p->setJustification(Printer::JUSTIFY_LEFT);
        $this->separateur($p);
    }

    private function separateur(Printer $p): void
    {
        $p->text(str_repeat('-', $this->colonnes())."\n");
    }

    /** « Texte à gauche ........... montant à droite » sur la largeur du ticket. */
    public function ligne(string $gauche, string $droite): string
    {
        $largeur = $this->colonnes();
        $gauche = mb_strimwidth($gauche, 0, max(1, $largeur - mb_strlen($droite) - 1));

        return $gauche.str_repeat(' ', max(1, $largeur - mb_strlen($gauche) - mb_strlen($droite))).$droite."\n";
    }

    private function couper(string $texte): string
    {
        return wordwrap($texte, $this->colonnes(), "\n", true);
    }

    private function colonnes(): int
    {
        return config('imprimante.colonnes', 42);
    }

    private function kmf($v): string
    {
        return number_format((float) $v, 0, ',', ' ');
    }

    private function qte($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 3, ',', ' '), '0'), ',');
    }
}
