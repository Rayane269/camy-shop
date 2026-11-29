<?php

namespace Database\Seeders;

use App\Enums\StatutDevis;
use App\Enums\TypeClient;
use App\Enums\TypeMouvement;
use App\Enums\TypeProduit;
use App\Models\Categorie;
use App\Models\Client;
use App\Models\CommandeAchat;
use App\Models\Depot;
use App\Models\Devis;
use App\Models\Fournisseur;
use App\Models\ListeScolaire;
use App\Models\Marque;
use App\Models\Produit;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Database\Seeder;

/** Données d'exemple d'une librairie comorienne, pour essayer l'application (php artisan db:seed --class=DemoSeeder). */
class DemoSeeder extends Seeder
{
    public function run(StockService $stock): void
    {
        if (Produit::exists()) {
            return;
        }

        Fournisseur::firstOrCreate(['nom' => 'Hachette Éducation — export'], ['pays' => 'France', 'devise' => 'EUR']);
        Fournisseur::firstOrCreate(['nom' => 'Librairie de Madagascar'], ['pays' => 'Madagascar', 'devise' => 'MGA']);
        Fournisseur::firstOrCreate(['nom' => 'Dar es Salaam Stationery Ltd'], ['pays' => 'Tanzanie', 'devise' => 'TZS']);
        Fournisseur::firstOrCreate(['nom' => 'Dubai Office Supplies'], ['pays' => 'Émirats arabes unis', 'devise' => 'AED']);

        $cat = fn (string $nom) => Categorie::where('nom', $nom)->value('id');
        $marque = fn (?string $nom) => $nom ? Marque::firstOrCreate(['nom' => $nom])->id : null;

        $magasin = Depot::where('code', 'MAG')->first();
        $reserve = Depot::where('code', 'RES')->first();

        // [référence, code-barre, nom, type, catégorie, marque, unité, achat, détail, gros, gros dès, seuil, niveau]
        $fournitures = [
            ['CAH-96-GC', '3020120014142', 'Cahier 96 pages grands carreaux 17×22', 'fourniture', 'Cahiers', 'Clairefontaine', 'piece', 220, 350, 300, 12, 100, null],
            ['CAH-200-GC', '3020120014203', 'Cahier 200 pages grands carreaux 24×32', 'fourniture', 'Cahiers', 'Clairefontaine', 'piece', 600, 900, 800, 6, 50, null],
            ['CAH-48-PC', null, 'Cahier 48 pages petits carreaux (local)', 'fourniture', 'Cahiers', null, 'piece', 100, 175, 150, 20, 200, null],
            ['STY-BIC-B', '3086123001019', 'Stylo à bille bleu Cristal', 'fourniture', 'Stylos', 'BIC', 'piece', 60, 100, 80, 20, 200, null],
            ['STY-BIC-R', '3086123001026', 'Stylo à bille rouge Cristal', 'fourniture', 'Stylos', 'BIC', 'piece', 60, 100, 80, 20, 100, null],
            ['CRA-HB', '3086123002016', 'Crayon à papier HB', 'fourniture', 'Crayons et gommes', 'BIC', 'piece', 40, 75, 60, 24, 100, null],
            ['GOM-BL', null, 'Gomme blanche', 'fourniture', 'Crayons et gommes', null, 'piece', 30, 50, 40, 24, 100, null],
            ['ARD-A4', null, 'Ardoise blanche A4 + feutre', 'fourniture', 'Ardoises et craies', null, 'piece', 500, 1000, 800, 10, 30, 'CP'],
            ['KIT-GEO', null, 'Kit de géométrie (règle, équerre, rapporteur, compas)', 'fourniture', 'Géométrie', 'Maped', 'piece', 900, 1500, 1250, 10, 20, '6e'],
            ['CART-PRIM', null, 'Cartable primaire 2 compartiments', 'fourniture', 'Cartables et trousses', null, 'piece', 3500, 6000, 5000, 5, 10, null],
            ['PROT-CAH', null, 'Protège-cahier plastique 17×22', 'fourniture', 'Protège-cahiers et couvre-livres', null, 'piece', 50, 100, 75, 20, 100, null],
            ['PLAST-ML', null, 'Plastique couvre-livre transparent (au mètre)', 'fourniture', 'Protège-cahiers et couvre-livres', null, 'metre', 150, 300, 250, 10, 50, null],
            ['CALC-FX', '4549526612022', 'Calculatrice scientifique fx-92', 'fourniture', 'Calculatrices', 'Casio', 'piece', 9000, 13500, 12500, 5, 5, '4e'],
            ['RAM-A4-80', '3329680001019', 'Ramette papier A4 80 g (500 feuilles)', 'bureautique', 'Papier ramette (A4, A3)', 'Double A', 'rame', 3000, 4000, 3600, 5, 20, null],
            ['CLAS-A4', null, 'Classeur A4 dos 8 cm', 'bureautique', 'Classement (classeurs, chemises)', 'Elba', 'piece', 1200, 2000, 1750, 10, 20, null],
            ['CART-HP305', '0190781035133', 'Cartouche HP 305 noire', 'bureautique', 'Cartouches et toners', 'HP', 'piece', 6000, 9000, 8500, 3, 5, null],
            ['REG-COUR', null, 'Registre courrier arrivée / départ 200 pages', 'bureautique', 'Registres et imprimés administratifs', null, 'piece', 2000, 3500, 3000, 5, 5, null],
        ];

        // [référence, ISBN, titre, catégorie, auteur, éditeur, année, achat, détail, gros, niveau, matière, seuil]
        $livres = [
            ['MAN-MATH-CM2', '9782011174451', 'Pour comprendre les mathématiques CM2', 'Primaire', 'J.-P. Blanc', 'Hachette Éducation', 2019, 5200, 7500, 6800, 'CM2', 'Mathématiques', 10],
            ['MAN-FR-CM2', '9782011175120', 'Pour comprendre le français CM2', 'Primaire', 'M. Fourquet', 'Hachette Éducation', 2019, 5200, 7500, 6800, 'CM2', 'Français', 10],
            ['MAN-LECT-CP', '9782091244341', 'Ribambelle CP — Série jaune', 'Primaire', null, 'Hatier', 2016, 4200, 6000, 5500, 'CP', 'Lecture', 10],
            ['MAN-MATH-6', '9782047338063', 'Myriade Mathématiques 6e', 'Collège', null, 'Bordas', 2021, 9000, 13000, 12000, '6e', 'Mathématiques', 5],
            ['MAN-SVT-3', '9782401054461', 'SVT 3e — Cycle 4', 'Collège', null, 'Hatier', 2020, 8500, 12500, 11500, '3e', 'SVT', 5],
            ['MAN-PHY-TD', '9782091729701', 'Physique-Chimie Terminale spécialité', 'Lycée', null, 'Nathan', 2020, 14000, 19500, 18000, 'Tle D', 'Physique-Chimie', 3],
            ['DIC-LAR-POCHE', '9782035983428', 'Dictionnaire Larousse de poche', 'Dictionnaires', null, 'Larousse', 2024, 4500, 6500, 6000, null, 'Français', 5],
            ['QURAN-HAFS', null, 'Le Saint Coran — lecture Hafs (arabe)', 'Religion', null, 'Dar Al-Ma\'rifah', 2022, 3500, 5500, 5000, null, 'Arabe', 10],
            ['QAIDA-NUR', null, 'Al-Qaida An-Nouraniya (apprentissage de l\'arabe)', 'Enseignement coranique / arabe', null, null, 2021, 600, 1000, 800, 'Maternelle', 'Arabe', 20],
        ];

        foreach ($fournitures as [$ref, $ean, $nom, $type, $c, $m, $unite, $achat, $vente, $gros, $qteGros, $seuil, $niveau]) {
            $p = Produit::create([
                'reference' => $ref, 'code_barre' => $ean, 'nom' => $nom, 'type' => $type,
                'categorie_id' => $cat($c), 'marque_id' => $marque($m), 'unite' => $unite,
                'prix_vente' => $vente, 'prix_gros' => $gros, 'qte_gros' => $qteGros, 'seuil_alerte' => $seuil, 'niveau' => $niveau,
            ]);
            $qte = $unite === 'metre' ? 300 : $seuil * 3;
            $stock->mouvement($p, $magasin, TypeMouvement::Entree, $qte, $achat, 'Stock initial');
            $stock->mouvement($p, $reserve, TypeMouvement::Entree, $qte * 2, $achat, 'Stock initial');
        }

        foreach ($livres as [$ref, $isbn, $titre, $c, $auteur, $editeur, $annee, $achat, $vente, $gros, $niveau, $matiere, $seuil]) {
            $p = Produit::create([
                'reference' => $ref, 'code_barre' => $isbn, 'isbn' => $isbn, 'nom' => $titre, 'type' => TypeProduit::Manuel,
                'categorie_id' => $cat($c), 'auteur' => $auteur, 'editeur' => $editeur, 'annee_edition' => $annee,
                'prix_vente' => $vente, 'prix_gros' => $gros, 'seuil_alerte' => $seuil, 'niveau' => $niveau, 'matiere' => $matiere,
            ]);
            $stock->mouvement($p, $magasin, TypeMouvement::Entree, $seuil * 2, $achat, 'Stock initial');
        }

        // Paquets et cartons : un scan = 10 cahiers, une boîte de 50 stylos, un carton de 5 ramettes
        $p = fn (string $ref) => Produit::where('reference', $ref)->first();
        $p('CAH-96-GC')->conditionnements()->createMany([
            ['nom' => 'Paquet de 10', 'quantite' => 10, 'code_barre' => '3020120014159', 'prix_vente' => 3200, 'prix_gros' => 2900],
            ['nom' => 'Carton de 100', 'quantite' => 100, 'prix_vente' => 29000, 'prix_gros' => 27000],
        ]);
        $p('STY-BIC-B')->conditionnements()->create(['nom' => 'Boîte de 50', 'quantite' => 50, 'code_barre' => '3086123001507', 'prix_vente' => 4000, 'prix_gros' => 3500]);
        $p('RAM-A4-80')->conditionnements()->create(['nom' => 'Carton de 5 rames', 'quantite' => 5, 'code_barre' => '3329680001057', 'prix_vente' => 19000, 'prix_gros' => 17500]);

        // Un manuel en rupture et un en stock bas, pour voir les alertes de la rentrée
        $stock->inventorier($p('MAN-MATH-6'), $magasin, 0, 'Démo : rupture');
        $stock->inventorier($p('MAN-PHY-TD'), $magasin, 2, 'Démo : stock bas');

        // Clients types : une école, une administration, un revendeur des îles
        $this->call(UserSeeder::class); // idempotent : garantit un administrateur
        $admin = User::where('role', 'admin')->first();

        Client::firstOrCreate(['nom' => 'École privée Fundi Said Mohamed'], [
            'type' => TypeClient::Ecole, 'telephone' => '+269 773 11 22', 'ile' => 'ngazidja', 'localite' => 'Moroni',
            'contact' => 'M. Ahmed (directeur)', 'plafond_credit' => 500000,
        ]);
        $ministere = Client::firstOrCreate(['nom' => 'Ministère de l\'Éducation nationale — DAF'], [
            'type' => TypeClient::Administration, 'telephone' => '+269 773 44 55', 'ile' => 'ngazidja', 'localite' => 'Moroni',
            'contact' => 'Service des achats', 'nif' => 'NIF-ADM-0001',
        ]);
        Client::firstOrCreate(['nom' => 'Librairie Al-Kamar (Mutsamudu)'], [
            'type' => TypeClient::Revendeur, 'telephone' => '+269 335 66 77', 'ile' => 'ndzuani', 'localite' => 'Mutsamudu',
            'plafond_credit' => 300000,
        ]);
        Client::firstOrCreate(['nom' => 'Mme Fatima Said'], ['telephone' => '+269 332 10 10', 'ile' => 'ngazidja', 'localite' => 'Iconi']);

        // Listes scolaires de la rentrée (telles que les écoles les remettent aux parents)
        $fundi = Client::where('nom', 'École privée Fundi Said Mohamed')->first();
        $annee = ListeScolaire::anneeEnCours();
        $listes = [
            ['École privée Fundi Said Mohamed', 'CM2', $fundi, [
                ['MAN-MATH-CM2', 'Pour comprendre les maths CM2 (Hachette)', 1],
                ['MAN-FR-CM2', 'Pour comprendre le français CM2 (Hachette)', 1],
                ['DIC-LAR-POCHE', 'Dictionnaire Larousse de poche', 1],
                ['CAH-96-GC', 'Cahiers 96 pages grands carreaux', 8],
                ['CAH-200-GC', 'Cahiers 200 pages grands carreaux', 2],
                ['STY-BIC-B', 'Stylos bleus', 4],
                ['STY-BIC-R', 'Stylos rouges', 2],
                ['CRA-HB', 'Crayons à papier HB', 2],
                ['GOM-BL', 'Gomme', 1],
                ['KIT-GEO', 'Règle, équerre, rapporteur, compas', 1],
                ['PROT-CAH', 'Protège-cahiers', 10],
                [null, 'Blouse blanche (non vendue ici)', 1],
                ['CALC-FX', 'Calculatrice', 1, true],
            ]],
            ['École privée Fundi Said Mohamed', '6e', $fundi, [
                ['MAN-MATH-6', 'Myriade Mathématiques 6e (Bordas)', 1],
                ['CAH-200-GC', 'Cahiers 200 pages', 6],
                ['CLAS-A4', 'Classeur A4', 1],
                ['STY-BIC-B', 'Stylos bleus', 4],
                ['KIT-GEO', 'Kit de géométrie', 1],
                ['CALC-FX', 'Calculatrice scientifique', 1],
            ]],
            ['EPP Moroni Iroungoudjani', 'CP', null, [
                ['MAN-LECT-CP', 'Ribambelle CP série jaune', 1],
                ['QAIDA-NUR', 'Qaida Nouraniya', 1],
                ['CAH-48-PC', 'Cahiers 48 pages', 6],
                ['ARD-A4', 'Ardoise + feutre', 1],
                ['CRA-HB', 'Crayons', 3],
                ['GOM-BL', 'Gommes', 2],
            ]],
        ];
        foreach ($listes as [$ecole, $niveau, $clientEcole, $lignes]) {
            $liste = ListeScolaire::create(['ecole' => $ecole, 'niveau' => $niveau, 'annee_scolaire' => $annee, 'client_id' => $clientEcole?->id]);
            foreach ($lignes as $i => $l) {
                $liste->lignes()->create([
                    'produit_id' => $l[0] ? $p($l[0])->id : null, 'designation' => $l[1], 'quantite' => $l[2],
                    'facultatif' => $l[3] ?? false, 'ordre' => $i,
                ]);
            }
        }

        // Proforma demandée par le ministère (bon de commande à venir)
        $devis = Devis::create([
            'client_id' => $ministere->id, 'user_id' => $admin->id, 'objet' => 'Fournitures de bureau — 1er trimestre',
            'reference_client' => 'DA n° 2026/045', 'statut' => StatutDevis::Envoye, 'date_devis' => today(),
            'valable_jusqu_au' => today()->addDays(30), 'conditions' => config('boutique.conditions_devis'),
        ]);
        foreach ([['RAM-A4-80', 50], ['CLAS-A4', 40], ['CART-HP305', 10], ['REG-COUR', 12], ['STY-BIC-B', 200]] as $i => [$ref, $qte]) {
            $produit = $p($ref);
            $devis->lignes()->create([
                'produit_id' => $produit->id, 'designation' => $produit->nom, 'quantite' => $qte,
                'prix_unitaire' => $ministere->prixPour($produit, $qte), 'ordre' => $i,
            ]);
        }
        $devis->lignes()->create(['designation' => 'Livraison au ministère', 'quantite' => 1, 'prix_unitaire' => 5000, 'ordre' => 9]);
        $devis->recalculer();

        // Commande de manuels pour la rentrée, en euros, avec fret et dédouanement
        $commande = CommandeAchat::create([
            'fournisseur_id' => Fournisseur::where('nom', 'Hachette Éducation — export')->value('id'),
            'user_id' => $admin->id, 'statut' => 'commandee', 'date_commande' => today()->subDays(20),
            'date_livraison_prevue' => today()->addDays(25), 'reference_fournisseur' => 'CDE-HE-88412',
            'devise' => 'EUR', 'taux_change' => 491.96775,
            'frais_transport' => 350000, 'frais_douane' => 180000, 'frais_transit' => 45000,
        ]);
        $commande->lignes()->createMany([
            ['produit_id' => $p('MAN-MATH-CM2')->id, 'quantite' => 60, 'prix_unitaire' => 9.5],
            ['produit_id' => $p('MAN-FR-CM2')->id, 'quantite' => 60, 'prix_unitaire' => 9.5],
            ['produit_id' => $p('MAN-MATH-6')->id, 'quantite' => 40, 'prix_unitaire' => 16.9],
        ]);
    }
}
