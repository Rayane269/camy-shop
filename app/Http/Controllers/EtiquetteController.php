<?php

namespace App\Http\Controllers;

use App\Models\Conditionnement;
use App\Models\Produit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Planche d'étiquettes A4 (3 × 8 = 24 étiquettes 70 × 37 mm) avec code-barre, à coller sur les
 * articles qui n'en ont pas (beaucoup de fournitures arrivent en vrac) ou sur les rayons.
 *
 *   ?produits=12,15&n=3            → 3 étiquettes de chaque article
 *   ?produits=12:30,15:6           → 30 étiquettes de l'article 12, 6 de l'article 15
 *   ?conditionnements=4:10         → 10 étiquettes du paquet n° 4
 *   &decalage=5                    → laisser les 5 premières cases vides (planche déjà entamée)
 */
class EtiquetteController extends Controller
{
    public function __invoke(Request $request): View
    {
        abort_unless($request->user()->peutGererStock() || $request->user()->peutEncaisser(), 403);

        $parDefaut = max(1, min(500, (int) $request->query('n', 1)));
        $etiquettes = [];

        foreach ($this->demandes($request->query('produits')) as [$id, $n]) {
            if ($p = Produit::find($id)) {
                $etiquette = [
                    'nom' => $p->nom,
                    'sous_titre' => $p->sous_titre,
                    'prix' => (float) $p->prix_vente,
                    'code' => $p->code_barre ?: ($p->isbn ?: $p->reference),
                ];
                array_push($etiquettes, ...array_fill(0, $n ?? $parDefaut, $etiquette));
            }
        }

        foreach ($this->demandes($request->query('conditionnements')) as [$id, $n]) {
            if ($c = Conditionnement::with('produit')->find($id)) {
                $etiquette = [
                    'nom' => $c->designation(),
                    'sous_titre' => rtrim(rtrim(number_format((float) $c->quantite, 3, ',', ' '), '0'), ',').' unités',
                    'prix' => (float) $c->prix_vente,
                    // Sans code-barre propre, on imprime « C<id> » : la caisse le reconnaît (voir Produit::parCode)
                    'code' => $c->code_barre ?: 'C'.str_pad((string) $c->id, 6, '0', STR_PAD_LEFT),
                ];
                array_push($etiquettes, ...array_fill(0, $n ?? $parDefaut, $etiquette));
            }
        }

        abort_if(empty($etiquettes), 404, 'Aucun article à étiqueter.');

        $decalage = max(0, min(23, (int) $request->query('decalage', 0)));

        return view('impression.etiquettes', [
            'cases' => array_merge(array_fill(0, $decalage, null), array_slice($etiquettes, 0, 2000)),
        ]);
    }

    /** « 12,15:30 » → [[12, null], [15, 30]] */
    private function demandes(?string $liste): array
    {
        return collect(explode(',', (string) $liste))
            ->map(fn ($morceau) => explode(':', trim($morceau)))
            ->filter(fn ($p) => ctype_digit($p[0] ?? ''))
            ->map(fn ($p) => [(int) $p[0], isset($p[1]) && ctype_digit($p[1]) ? max(1, min(500, (int) $p[1])) : null])
            ->values()->all();
    }
}
