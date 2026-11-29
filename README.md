# Camy Gestion

Application tout-en-un de la **Librairie Camy** (Moroni Iroungoudjani, Comores) : caisse, stock, manuels et fournitures,
listes scolaires, commandes avec acomptes, proformas et factures pour les écoles et les administrations, achats
fournisseurs, trésorerie, personnel.
Elle tourne **en local** sur le PC serveur de la librairie : la caisse et le bureau s'y connectent par le navigateur,
sans besoin d'internet.

**Technologies :** Laravel 12, Livewire 4 + Tailwind 4 (espace caisse), Filament 5 (back-office), PostgreSQL 16,
Docker (FrankenPHP), service Python pour l'imprimante et l'afficheur du poste de caisse.

Contact : librairiecamy@yahoo.fr — +269 773 01 69 / 333 01 69 / 334 57 53

## Le réseau de la librairie

```
 PC serveur Windows 192.168.8.111            Poste caisse Debian 192.168.8.102
 Docker : application + PostgreSQL   ◀────▶  navigateur (caisse)  http://192.168.8.111:8000
          + sauvegardes                       service peripheriques :5000
                                               ├─ imprimante tickets 80 mm  /dev/lp0 (+ tiroir)
                                               └─ afficheur client VFD      /dev/ttyUSB0
```

- Installation du serveur : **[docs/INSTALLATION-WINDOWS.md](docs/INSTALLATION-WINDOWS.md)**
- Installation du poste Debian (imprimante, afficheur) : **[peripheriques/README.md](peripheriques/README.md)**

## Deux espaces, une seule connexion (`/connexion`)

| Adresse | Pour qui | Contenu |
|---|---|---|
| `/` | caissiers (et admin/gérant quand ils vendent) | accueil, nouvelle vente, mes ventes, commandes, clients, scanner retour, clôture |
| `/admin` | admin, gérant, magasinier | articles, stock, listes scolaires, proformas, ventes, achats, trésorerie, personnel, réglages |

Comptes créés à l'installation : `admin@camy.km` / `admin1234` et `caisse@camy.km` / `caisse1234` —
**à changer immédiatement** (un bandeau rouge le rappelle tant que ce n'est pas fait).

---

## Ce qui est propre à une librairie comorienne

### Articles
- Trois familles : **fournitures scolaires**, **manuels / livres**, **bureautique**.
- Livres : **ISBN** (scanné au dos, tirets acceptés), auteur, éditeur, année d'édition, **niveau** (CP… Terminale) et matière.
  La caisse retrouve un livre par son titre, son auteur ou son ISBN.
- **Prix détail / prix gros** : le prix gros s'applique toujours aux **écoles** et **revendeurs**, et à tout client
  à partir d'une quantité (ex. 12 cahiers).
- **Conditionnements** : paquet de 10, rame, boîte de 50, carton… chacun avec son code-barre et son prix. Un scan du
  paquet ajoute le paquet ; le stock reste compté à l'unité.
- **Étiquettes code-barre** (planche A4 de 24) pour les fournitures sans code-barre et les paquets :
  bouton *Étiquettes* sur la fiche article, ou sélection multiple dans la liste.

### Listes scolaires (*Écoles et listes*)
- La liste de chaque classe, par école et par année scolaire, recopiée telle que l'école la remet aux parents.
- **À la caisse** : bouton *Liste scolaire* → le parent apporte sa liste, tout passe au panier d'un clic
  (facultatifs en option, lignes « pas au catalogue » signalées).
- Liste imprimable **avec les prix** pour les parents, copie pour l'année suivante, **proforma pour toute la classe**
  au prix gros, **commande de colis** de rentrée.

### Commandes, réservations et acomptes
- Manuel pas encore arrivé, colis de rentrée à préparer : à la caisse, *Réserver / commande avec acompte*.
  Rien ne sort du stock, l'acompte est encaissé et un **reçu** est imprimé (avec code-barre).
- Page **Commandes** de la caisse : verser un autre acompte, *Prête* (+ message WhatsApp au client), **Livrer**
  (scan du reçu → la vente s'ouvre avec les prix de la réservation et l'acompte déjà déduit), annuler, rendre l'acompte.
- Chaque client a un **solde d'acompte / avoir** : un retour peut être remboursé **en avoir** au lieu d'espèces,
  à utiliser sur un prochain achat (mode de paiement *Acompte / avoir*). L'argent n'est jamais compté deux fois en
  trésorerie ni à la clôture.

### Écoles, administrations, entreprises
- Types de clients : particulier, école, administration, entreprise / ONG, revendeur.
- **Proforma** (le document demandé par les ministères et mairies) avec la référence de la demande, puis
  **facture** avec le **n° de bon de commande**, échéance, acomptes, **relevé de compte** et relances WhatsApp.
- Achats fournisseurs en **EUR, USD, MGA, TZS, AED, CNY** avec fret, douane et transitaire répartis dans le coût de revient.

---

## L'espace caisse

1. **Accueil** : ouvrir la caisse avec le fond de caisse.
2. **Nouvelle vente** : la douchette marche partout (code-barre, ISBN, paquet, étiquette maison), bip à chaque scan,
   recherche par nom ou auteur (F2), client *comptoir* ou *fidèle*, liste scolaire, acompte.
3. **Paiements** : espèces + MVola / Huri Money / carte / acompte, boutons billets, monnaie rendue. **Valider : F9** → ticket.
4. **Ticket** : en-tête de la librairie, articles, **nombre d'articles en grand**, net à payer, paiements, code-barre.
5. **Scanner retour** : scanner le ticket → retour (remise proratisée, remise en stock), **48 h maximum** pour un
   caissier (`BOUTIQUE_DELAI_RETOUR_HEURES`), remboursement en espèces ou **en avoir**.
6. **Clôturer ma caisse** : comptage billet par billet, écart, rapport imprimable **envoyé par email**.

**Afficheur client** : `AFFICHEUR_MODE=debian` pour l'afficheur VFD du poste Debian (dernier article, total, monnaie,
« Merci »), ou `navigateur` pour un 2ᵉ écran (bouton « écran » dans la barre, puis F11).

Règles appliquées côté serveur (`App\Services\CaisseService`) : prix recalculés au serveur (seuls admin et gérant
modifient un prix), remise caissier limitée (`BOUTIQUE_REMISE_MAX_CAISSIER`), crédit interdit au client comptoir et
limité au plafond du client, acompte limité au solde du client.

## Le bureau (`/admin`)

- **Ventes** : proformas → factures (acompte, échéance, bon de commande), toutes les ventes en A4 / PDF, encaissement
  au bureau (virement, chèque, mobile money), créances et relevés.
- **Écoles et listes** : listes scolaires, commandes et réservations.
- **Catalogue / Stock** : articles, conditionnements, catégories, dépôts (rayons, réserve), entrées, inventaires,
  transferts, mouvements. Le stock ne se modifie **jamais** directement : tout passe par `App\Services\StockService`
  (historique complet, pas de stock négatif, coût moyen pondéré pour des marges justes).
- **Achats** : commandes fournisseurs en devise, réceptions partielles au coût de revient réel.
- **Trésorerie** : comptes (caisse, banque, Huri Money, MVola), dépenses avec photo du reçu, transferts, rapports
  (CA, marge, dépenses, résultat, meilleures ventes) en PDF.
- **Personnel** : employés, présences (pointage à la connexion), avances, salaires, fiches de paie.
- **Administration** : utilisateurs, **Périphériques de caisse** (état du poste Debian, page de test, tiroir,
  essai de l'afficheur).

Documents : ajouter `?pdf=1` à l'adresse d'un document pour le télécharger en PDF. Infos imprimées : `BOUTIQUE_*` dans `.env`.

---

## Développement (sans Docker)

Prérequis : PHP 8.3 (extensions `pdo_pgsql` ou `pdo_sqlite`, `intl`, `zip`, `gd`, `bcmath`), Composer, Node.js 20+.

```bash
composer install
npm install
npm run build
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan db:seed --class=DemoSeeder   # données d'exemple : articles, listes, écoles, proforma
composer run dev
```

Pour essayer sans PostgreSQL : dans `.env`, `DB_CONNECTION=sqlite` (et commenter les autres `DB_*`), puis
`php artisan migrate:fresh --seed`. Pour imprimer sans le poste Debian : `IMPRIMANTE_MODE=navigateur` et `AFFICHEUR_MODE=navigateur`.

Tests : `php artisan test` (application) et `cd peripheriques && python3 -m unittest -v test_peripheriques` (service Debian).
