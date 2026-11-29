<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\CommandeAchat;
use App\Models\Devis;
use App\Models\ListeScolaire;
use App\Models\Paie;
use App\Models\Vente;
use App\Services\RapportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Documents A4 du bureau. Affichés dans le navigateur (imprimer / enregistrer),
 * ou téléchargés en PDF avec ?pdf=1 (à envoyer par email ou WhatsApp).
 */
class DocumentController extends Controller
{
    public function devis(Request $request, Devis $devis): Response
    {
        abort_unless($request->user()->estAdmin(), 403);
        $devis->load(['lignes.produit', 'client', 'user']);

        return $this->rendre($request, 'impression.devis', [
            'devis' => $devis,
            'titre' => 'Facture proforma',
            'numero' => $devis->numero,
            'date' => $devis->date_devis->format('d/m/Y'),
            'infos' => array_filter([
                'Valable jusqu\'au <b>'.$devis->valable_jusqu_au->format('d/m/Y').'</b>',
                $devis->reference_client ? 'Votre référence : <b>'.e($devis->reference_client).'</b>' : null,
            ]),
            'objet' => $devis->objet,
            'destinataire' => $this->client($devis->client),
        ], "Proforma-{$devis->numero}");
    }

    public function facture(Request $request, Vente $vente): Response
    {
        abort_unless($request->user()->estAdmin() || $request->user()->peutEncaisser(), 403);
        $vente->load(['lignes.produit', 'client', 'user', 'paiements']);

        $infos = [];
        if ($vente->resteDu() > 0 && $vente->date_echeance) {
            $infos[] = 'Échéance : <b>'.$vente->date_echeance->format('d/m/Y').'</b>';
        }
        if ($vente->reference_client) {
            $infos[] = 'Votre bon de commande : <b>'.e($vente->reference_client).'</b>';
        }
        if ($vente->devis) {
            $infos[] = 'Réf. proforma : '.$vente->devis->numero;
        }

        return $this->rendre($request, 'impression.facture', [
            'vente' => $vente,
            'titre' => 'Facture',
            'numero' => $vente->numero,
            'date' => $vente->created_at->format('d/m/Y'),
            'infos' => $infos,
            'destinataire' => $this->client($vente->client),
        ], "Facture-{$vente->numero}");
    }

    public function bonCommande(Request $request, CommandeAchat $commande): Response
    {
        abort_unless($request->user()->peutGererStock(), 403);
        $commande->load(['lignes.produit', 'fournisseur', 'user']);
        $f = $commande->fournisseur;

        return $this->rendre($request, 'impression.bon-commande', [
            'commande' => $commande,
            'titre' => 'Bon de commande',
            'numero' => $commande->numero,
            'date' => $commande->date_commande->format('d/m/Y'),
            'infos' => array_filter([$commande->reference_fournisseur ? 'Votre réf. : '.$commande->reference_fournisseur : null, 'Devise : '.$commande->devise]),
            'destinataire' => [
                'titre' => 'Fournisseur',
                'nom' => $f->nom,
                'lignes' => [$f->contact, $f->adresse, $f->pays, $f->telephone, $f->email],
            ],
        ], "Bon-de-commande-{$commande->numero}");
    }

    public function releve(Request $request, Client $client): Response
    {
        abort_unless($request->user()->estAdmin(), 403);
        $ventes = $client->ventes()->aCredit()->orderBy('created_at')->get();

        return $this->rendre($request, 'impression.releve', [
            'ventes' => $ventes,
            'acompte' => $client->soldeAcompte(),
            'titre' => 'Relevé de compte',
            'numero' => 'C'.str_pad((string) $client->id, 5, '0', STR_PAD_LEFT),
            'date' => now()->format('d/m/Y'),
            'destinataire' => $this->client($client),
        ], 'Releve-'.str($client->nom)->slug());
    }

    /** Liste scolaire avec les prix de la librairie (à remettre aux parents ou à l'école). */
    public function liste(Request $request, ListeScolaire $liste): Response
    {
        abort_unless($request->user()->estAdmin() || $request->user()->peutEncaisser() || $request->user()->peutGererStock(), 403);
        $liste->load('lignes.produit', 'client');

        return $this->rendre($request, 'impression.liste-scolaire', [
            'liste' => $liste,
            'titre' => 'Liste '.$liste->niveau,
            'numero' => $liste->annee_scolaire,
            'date' => now()->format('d/m/Y'),
            'objet' => $liste->ecole,
            'destinataire' => $liste->client ? $this->client($liste->client) : null,
        ], 'Liste-'.str($liste->ecole.' '.$liste->niveau)->slug());
    }

    private function client(Client $c): array
    {
        return [
            'titre' => 'Client',
            'nom' => $c->nom,
            'lignes' => [
                trim(($c->localite ?? '').($c->ile ? ' — '.$c->ile->label() : ''), ' —'),
                $c->adresse,
                $c->telephone ? 'Tél : '.$c->telephone : null,
                $c->email,
                $c->nif ? 'NIF : '.$c->nif : null,
            ],
        ];
    }

    public function rapport(Request $request, RapportService $service): Response
    {
        abort_unless($request->user()->estAdmin(), 403);
        $data = $request->validate(['du' => 'required|date', 'au' => 'required|date|after_or_equal:du']);
        $rapport = $service->calculer($data['du'], $data['au']);

        return $this->rendre($request, 'impression.rapport-gestion', [
            'rapport' => $rapport,
            'titre' => 'Rapport de gestion',
            'numero' => '',
            'date' => now()->format('d/m/Y'),
            'destinataire' => ['titre' => 'Période', 'nom' => 'Du '.$rapport['du']->format('d/m/Y').' au '.$rapport['au']->format('d/m/Y'), 'lignes' => []],
        ], 'Rapport-'.$rapport['du']->format('Y-m-d').'-'.$rapport['au']->format('Y-m-d'));
    }

    public function fichePaie(Request $request, Paie $paie): Response
    {
        abort_unless($request->user()->estAdmin(), 403);
        $paie->load('employe', 'compte');
        $avances = $paie->estPayee()
            ? $paie->avancesDeduites()->orderBy('date')->get()
            : $paie->employe->avances()->whereNull('paie_id')->whereDate('date', '<=', $paie->debutMois()->endOfMonth())->orderBy('date')->get();

        return $this->rendre($request, 'impression.fiche-paie', [
            'paie' => $paie,
            'avances' => $avances,
            'titre' => 'Fiche de paie',
            'numero' => $paie->libelleMois(),
            'date' => ($paie->payee_le ?? today())->format('d/m/Y'),
            'destinataire' => ['titre' => 'Employé(e)', 'nom' => $paie->employe->nom, 'lignes' => [$paie->employe->poste, $paie->employe->telephone]],
        ], 'Fiche-paie-'.$paie->mois.'-'.str($paie->employe->nom)->slug());
    }

    private function rendre(Request $request, string $vue, array $donnees, string $nomFichier): Response
    {
        if ($request->boolean('pdf')) {
            return Pdf::loadView($vue, $donnees + ['pdf' => true])
                ->setOption('enable_font_subsetting', true) // PDF léger, facile à envoyer par WhatsApp
                ->setPaper('a4')
                ->download($nomFichier.'.pdf');
        }

        return response()->view($vue, $donnees);
    }
}
