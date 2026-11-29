# Ray Gestion

Application de gestion du magasin **Ray Multitech** (électricité et énergie solaire, Comores).
Elle tourne **en local** sur un serveur du magasin : la caisse et le bureau s'y connectent par le navigateur, sans besoin d'internet.

**Technologies :** Laravel 12, Livewire 4 + Tailwind 4 (espace caisse), Filament 5 (back-office), PostgreSQL 16, Docker (FrankenPHP).

## Deux espaces, une seule connexion (`/connexion`)

| Adresse | Pour qui | Contenu |
|---|---|---|
| `/` | caissiers (et admin/gérant quand ils vendent) | accueil, nouvelle vente, mes ventes, clients, scanner retour, clôture |
| `/admin` | admin, gérant, magasinier | catalogue, stock, achats, toutes les ventes, sessions de caisse, chantiers, SAV, utilisateurs |
| `/tech` | techniciens (sur téléphone) | mes chantiers, fiche chantier (matériel, photos, signature), atelier SAV |

Un caissier ou un technicien qui tape `/admin` est renvoyé vers son espace.

---

## Installation avec Docker (recommandé, identique au futur serveur du magasin)

Prérequis : [Docker Desktop](https://www.docker.com/products/docker-desktop/) et Git.

```bash
git clone https://github.com/<ton-compte>/ray-gestion.git
cd ray-gestion
cp .env.example .env
docker compose run --rm --entrypoint "php artisan key:generate --show" app
```

Copie la clé affichée (`base64:...`) dans `.env` sur la ligne `APP_KEY=`, puis :

```bash
docker compose up -d --build
```

Ouvre **http://localhost:8000**. Depuis un autre poste du réseau : `http://<IP-du-serveur>:8000`.

## Installation sans Docker (développement)

Prérequis : PHP 8.3 (extensions `pdo_pgsql` ou `sqlite3`, `intl`, `zip`, `gd`, `bcmath`), Composer, Node.js 20+.

```bash
composer install
npm install
npm run build
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
composer run dev
```

`composer run dev` lance en même temps le serveur, Vite (CSS à chaud) et la file d'attente des emails.
Sans lui : `php artisan serve` (et `npm run build` après chaque `git pull`).

> Pour tester rapidement sans PostgreSQL : dans `.env`, mettre `DB_CONNECTION=sqlite` (et commenter les autres `DB_*`), puis `php artisan migrate:fresh --seed`.

## Comptes par défaut

| Rôle | Email | Mot de passe |
|---|---|---|
| Administrateur | `admin@raymultitech.com` | `admin1234` |
| Caissier | `caisse@raymultitech.com` | `caisse1234` |
| Technicien 1 | `tech1@raymultitech.com` | `tech1234` |
| Technicien 2 | `tech2@raymultitech.com` | `tech1234` |

**À changer immédiatement** (menu Administration › Utilisateurs).

## Commandes utiles

```bash
docker compose logs -f app                        # voir les journaux
docker compose exec app php artisan migrate       # appliquer de nouvelles migrations
docker compose exec app php artisan test          # lancer les tests
git pull && docker compose up -d --build          # mettre à jour l'application
```

Sauvegardes : le service `backup` écrit chaque jour un fichier `.dump` dans `./backups` (30 derniers gardés).
Restauration :

```bash
docker compose exec -T db pg_restore -U ray -d ray_gestion --clean < backups/<fichier>.dump
```

---

## L'espace caisse

1. **Accueil** : ouvrir la caisse avec le fond de caisse, puis suivre la journée (ventes, espèces, mobile money).
2. **Nouvelle vente** : la **douchette marche partout** (pas besoin de cliquer dans un champ), bip à chaque scan,
   « dernière détection », recherche par nom (F2), client *comptoir* ou *fidèle* (recherche / création par téléphone).
3. **Paiements** : espèces + MVola / Huri Money / carte, boutons billets, monnaie rendue. **Valider : F9** → ticket imprimé.
4. **Scanner retour** (bouton rouge) : scanner le code-barre du ticket → la vente s'ouvre pour le retour.
5. **Clôturer ma caisse** : comptage billet par billet, écart, rapport imprimable **envoyé par email** au patron.

**Affichage client (2ᵉ écran)** : bouton « écran » dans la barre → une fenêtre s'ouvre ; la glisser sur le
2ᵉ écran et appuyer sur F11. Elle affiche le panier et le total en direct, puis « Merci ». Aucun serveur
supplémentaire : la caisse et l'écran communiquent dans le navigateur (BroadcastChannel).

**Ticket sans fenêtre d'impression** : définir l'imprimante thermique par défaut et lancer Chrome/Chromium avec
`--kiosk-printing` : `chromium --kiosk-printing http://localhost:8000/vente`.

**Email de clôture** : renseigner `BOUTIQUE_EMAIL_RAPPORT` et `MAIL_*` dans `.env`. L'email part par la file
d'attente (service `worker` dans Docker, ou `php artisan queue:work`) : sans internet, il est réessayé
automatiquement pendant 7 jours.

Règles appliquées côté serveur (`App\Services\CaisseService`) :
- prix recalculés au serveur ; seuls admin et gérant peuvent modifier un prix ;
- remise caissier limitée (`BOUTIQUE_REMISE_MAX_CAISSIER`, 10 % par défaut) ;
- monnaie rendue uniquement sur les espèces ;
- crédit interdit au « client comptoir » et limité au plafond du client ;
- retours : remise proratisée, la dette est réduite avant tout remboursement.

## Accès à distance (techniciens sur les chantiers)

Par **Tailscale**, un réseau privé : chaque technicien installe l'application Tailscale sur son téléphone, puis ouvre
`https://ray-gestion.xxxx.ts.net`. Le serveur reste au magasin et **n'est pas visible sur internet**.
Guide pas à pas : **[docs/ACCES-DISTANCE.md](docs/ACCES-DISTANCE.md)**.

À distance : seuls les rôles de `ACCES_INTERNET_ROLES` (par défaut `technicien`) se connectent, la caisse est
toujours refusée, les mots de passe d'origine aussi. Chacun change le sien via « Mon mot de passe ».

## Chantiers d'installation

1. **Planifier** : depuis un devis accepté (*Planifier le chantier* : date, chef, équipe, consignes) ou
   *Installations › Chantiers › Nouveau*. Le matériel du devis devient le matériel prévu.
2. **Sur le terrain** (`/tech`, téléphone du technicien) : appeler / WhatsApp / itinéraire,
   *Je suis sur place* (position GPS enregistrée), **Charger** le matériel (sortie de stock, scan des n° de série),
   photos avant / pendant / après, journal, **Rapporter** ce qui n'a pas été posé, **Terminer** avec compte rendu
   et **signature du client au doigt**.
3. À la fin, les appareils posés passent au nom du client et **leur garantie démarre**.
4. **Facturer** le devis : le stock n'est pas sorti une deuxième fois (il l'a été par le chantier).
   Rapport d'intervention A4 / PDF (photos + signature) depuis la fiche chantier.

Les photos sont stockées dans `storage/app/public` : lancer une fois `php artisan storage:link`.

## Trésorerie et rapports (/admin → Trésorerie)

- **Comptes** : Caisse du magasin (espèces), Banque (carte, virement, chèque), Huri Money, MVola. Renseignez le
  **solde de départ** de chacun le jour où vous commencez (Trésorerie → Comptes → modifier).
- **Entrées et sorties** : chaque paiement client, remboursement et écart de clôture s'inscrit tout seul.
  Au bureau : boutons **Dépense** (avec photo du reçu), **Transfert** (ex. dépôt des espèces à la banque) et
  **Apport / retrait** (argent du patron). Une erreur ne s'efface pas : bouton **Annuler** (opération inverse).
- **Au comptoir** : écran de clôture → **Sortie** pour une petite dépense payée avec le tiroir (taxi, carburant…) ;
  les espèces attendues baissent d'autant et la sortie figure sur le rapport de clôture.
- **Fournisseurs** : sur une commande, **Payer le fournisseur** (acomptes possibles) ; le reste dû s'affiche.
  Les frais (fret, douane, transitaire) se saisissent en dépenses.
- **Rapports** : chiffre d'affaires, marge brute (au coût d'achat réel), dépenses par nature, résultat,
  meilleures ventes, catégories, vendeurs, argent reçu par compte ; situation du jour (trésorerie, stock,
  créances, dettes fournisseurs). Boutons **Imprimer** et **PDF**.

## Personnel (/admin → Personnel)

- **Employés** : salaire mensuel et, s'il en a un, son compte dans l'application. Au départ d'un employé,
  décochez « Fait partie du personnel » (l'historique reste).
- **Présences** : la première connexion du jour d'un employé pointe son arrivée (« En retard » après 8 h 15,
  réglable avec `PERSONNEL_HEURE_DEBUT` et `PERSONNEL_TOLERANCE_MINUTES`). Le bureau corrige d'un clic :
  absent, demi-journée, congé, malade. « Tous les autres présents » pointe ceux qui n'ont pas de compte (gardien…).
- **Avances** : sur la fiche de l'employé ; l'argent sort de la trésorerie et l'avance est retenue sur le salaire.
- **Salaires** : choisir le mois → *Préparer / recalculer* → primes éventuelles → *Payer* (sortie de trésorerie,
  « Salaires et primes ») → *Fiche* à imprimer et faire signer. Une journée d'absence = salaire ÷ 26
  (`PERSONNEL_JOURS_PAR_MOIS`) ; congé et maladie sont payés. Un mois payé ne peut plus être modifié.

## Messages WhatsApp aux clients

Boutons **WhatsApp** sur la vente (remercier / relancer), le devis, le dossier SAV prêt, le chantier planifié,
le contrat de maintenance, la fiche client et la page Créances. Le message s'ouvre déjà rédigé dans WhatsApp
(application ou WhatsApp Web) : il reste à appuyer sur Envoyer. Chaque message est noté sur la fiche du client.
Les textes se modifient dans `config/messages.php`. La caisse peut seulement remercier et prévenir qu'un appareil
est prêt ; les relances et les devis partent du bureau.

## Site raymultitech.com

Le magasin publie toutes les 10 minutes son catalogue (prix, photos, disponibilité) et les garanties sur le site,
et récupère les demandes de devis du formulaire (**Ventes → Demandes du site**, un clic pour créer le devis).
Installation : **[docs/SITE-WEB.md](docs/SITE-WEB.md)** (`php artisan site:config`, puis déposer
`site/ray-connecteur.php` et `ray-config.php` sur l'hébergement). Pages d'exemple : `site/exemple.html`.

## Calculateur solaire (/admin → Installations)

On liste les appareils du client (ampoules, frigo, TV, pompe…), leur puissance et leurs heures d'utilisation par jour.
L'application calcule la consommation, le nombre de panneaux, le parc de batteries (série/parallèle selon la tension),
l'onduleur (avec la pointe de démarrage des moteurs), choisit les produits **dans votre catalogue** et donne un prix.
« Créer le devis » transforme le kit en devis modifiable. Les hypothèses (ensoleillement 4,5 h, rendement, forfait de
main-d'œuvre, puissances types des appareils) se règlent dans `config/solaire.php`.

## Contrats de maintenance

- Depuis un chantier terminé : bouton **Contrat de maintenance** (client, adresse et GPS repris de l'installation).
- Le contrat fixe la fréquence (ex. tous les 6 mois) et le prix annuel. Quand une visite approche (15 jours), le
  contrat passe dans **À planifier** (tableau de bord + email chaque matin à 7 h 30 via le service `scheduler`).
- **Planifier la visite** crée un chantier « Entretien » pour le technicien, avec une liste de contrôle à cocher sur
  le téléphone (nettoyage, serrages, tension des batteries…) ; elle figure sur le rapport d'intervention signé.
- Fin de la visite → la suivante est programmée automatiquement. **Facturer l'année** crée une facture par période.
- Sans Docker, les rappels tournent avec `composer dev` (ou `php artisan schedule:work`).

## Imprimante de tickets Epson TM-T88III

Par défaut le ticket s'imprime par le navigateur. Pour l'**impression directe** (sans fenêtre, coupe du papier,
**ouverture du tiroir-caisse** sur paiement en espèces), dans `.env` :

```
IMPRIMANTE_MODE=reseau          # reseau | usb | cups | windows | navigateur
IMPRIMANTE_ADRESSE=192.168.1.50 # IP (réseau), /dev/usb/lp0 (USB Linux), nom CUPS, smb://PC/TM-T88III (Windows)
```

Puis `php artisan config:clear` et *Administration › Imprimante de tickets › Imprimer une page de test*.
Si l'imprimante ne répond pas, le ticket bascule automatiquement sur l'impression navigateur.

### TM-T88III en USB (serveur Ubuntu)

1. Brancher et allumer l'imprimante, puis vérifier qu'elle est vue : `ls /dev/usb/` doit afficher `lp0`.
   (Modèle à port série relié par un câble série-USB : c'est `/dev/ttyUSB0`, voir plus bas.)
2. Donner le droit d'écrire sur l'imprimante (une seule fois) : `sudo usermod -aG lp $USER`, puis fermer et rouvrir
   la session Ubuntu.
3. `.env` : `IMPRIMANTE_MODE=usb` et `IMPRIMANTE_ADRESSE=/dev/usb/lp0`.
4. **Avec Docker** : copier `docker-compose.override.example.yml` en `docker-compose.override.yml`
   (donne l'imprimante au conteneur), puis `docker compose up -d`.

**Câble série-USB** (`/dev/ttyUSB0`) : groupe `dialout` au lieu de `lp`, et régler la vitesse comme les
interrupteurs DIP de l'imprimante (9600 bauds par défaut) : `stty -F /dev/ttyUSB0 9600 cs8 -cstopb -parenb crtscts`.

## Numéros de série, garanties et SAV

Pour les produits marqués **« Suivi par numéro de série »** (onduleurs, batteries, panneaux…) :

- **Réception** d'une commande : un numéro par appareil reçu (la douchette fait un retour à la ligne par scan).
  Stock déjà présent avant l'application : *SAV › Numéros de série › Enregistrer des n° du stock existant*.
- **Caisse** : scanner l'**étiquette du numéro de série** sur le carton ajoute directement l'appareil au panier.
  Si on scanne le code produit, un champ « Scanner n° de série » apparaît sur la ligne. Un appareil déjà vendu est refusé.
- **Garantie** : démarre à la vente (durée = « Garantie » du produit), imprimée sur le ticket et la facture.
  Au bureau, une facture peut être faite sans numéros puis complétée : *Affecter les n° de série*.
- **Retour** : on coche les numéros des appareils rendus (remis en stock, ou mis de côté « défectueux »).
- **Comptoir « Garantie & SAV »** (espace caisse) : scanner un numéro → garantie, client, historique ;
  **Déposer en SAV** → bon de dépôt imprimé ; **Rendre au client** (avec encaissement si hors garantie).
- **Atelier** (*/admin › SAV*, rôle technicien) : diagnostic, statut, prix annoncé, historique, facturation.

## Le bureau (/admin, admin et gérant)

- **Ventes › Devis** : lignes du catalogue ou lignes libres (main d'œuvre, transport…), remise, validité.
  Imprimer / PDF → « Marquer envoyé / accepté » → **Convertir en facture** (dépôt de sortie, échéance, acompte).
- **Ventes › Ventes** : toute vente (caisse ou bureau) sort en **facture A4 / PDF**. « Encaisser » au bureau :
  virement, chèque, carte, mobile money. Les espèces passent toujours par une caisse ouverte.
- **Ventes › Créances clients** : qui doit combien, retards, **relevé de compte** imprimable.
- **Achats › Commandes fournisseurs** : prix en devise (USD, EUR, AED, CNY), taux de change, frais d'approche
  (fret, douane, transitaire, bateau inter-îles). Le **coefficient d'approche** et le coût de revient s'affichent en
  direct. **Réceptionner** (même en plusieurs fois) fait entrer le stock au coût de revient → marges justes.

Documents : ajouter `?pdf=1` à l'adresse d'un document pour le télécharger en PDF (bouton « PDF » dans l'admin).
Infos imprimées : `BOUTIQUE_*` dans `.env` (dont `BOUTIQUE_BANQUE` pour les coordonnées bancaires des factures).

## Règle d'or : le stock

Le stock ne se modifie **jamais** directement. Toute entrée, sortie, vente, transfert ou inventaire passe par
`App\Services\StockService`, qui :

- écrit une ligne dans `mouvements_stock` (historique complet : qui, quand, pourquoi) ;
- met à jour la quantité par dépôt dans `stocks`, avec un verrou (pas de stock négatif si deux ventes arrivent en même temps) ;
- recalcule le **prix d'achat moyen pondéré** (CUMP) à chaque entrée fournisseur, pour des marges justes.

## Feuille de route

- [x] **Phase 1a — Socle** : utilisateurs et rôles, catalogue (catégories, marques, produits), dépôts, stock et mouvements, clients, fournisseurs, tableau de bord des alertes
- [x] **Phase 1b — Caisse** : écran de vente (code-barres), paiements multiples (espèces, Huri Money, MVola, carte…), monnaie rendue, tarif pro, remise, vente à crédit avec plafond, ticket 80 mm, sessions de caisse avec clôture et écart, rapport imprimable, retours avec remboursement
- [x] **Phase 1b′ — Espace caisse séparé** (style camy-shop, couleurs Ray Multitech, 2ᵉ écran, email de clôture)
- [x] **Phase 1c — Bureau** : devis (lignes libres, statuts, PDF) → facture en un clic avec acompte et échéance, facture A4/PDF de toute vente, encaissement au bureau (virement, chèque, mobile money), créances clients et relevé de compte, commandes fournisseurs en devise avec frais d'approche, réceptions partielles au coût de revient réel
- [x] **Phase 2a — Numéros de série, garanties, SAV** : n° saisis à la réception, scannés à la vente (une seule vente possible par appareil), garantie imprimée sur ticket et facture, vérification de garantie au comptoir, dossiers SAV (bon de dépôt, atelier, facturation hors garantie, restitution)
- [x] **Phase 2b — Chantiers et espace technicien** : planification depuis le devis, espace mobile `/tech` (matériel, GPS, photos, signature), garanties démarrées à la pose, rapport d'intervention ; impression directe ESC/POS sur Epson TM-T88III avec tiroir-caisse
- [x] **Phase 2c — Calculateur solaire et contrats de maintenance** : dimensionnement à partir des appareils du client → kit chiffré au prix catalogue → devis en un clic ; contrats d'entretien (visites périodiques avec liste de contrôle sur le téléphone, rappel email chaque matin, message WhatsApp au client, facturation annuelle)
- [x] **Phase 3a — Trésorerie et rapports** : comptes (caisse, banque, Huri Money, MVola), journal des entrées/sorties alimenté automatiquement par les ventes, dépenses avec photo du reçu, sorties de caisse au comptoir, transferts, apports/retraits, paiements fournisseurs ; rapports (CA, marge, dépenses, résultat, meilleures ventes, catégories, vendeurs) imprimables en PDF
- [x] **Phase 3b — Personnel et messages** : fiches employés, présences (pointage automatique à la connexion, corrections au bureau), avances, salaires du mois (retenues d'absence, primes, avances) payés depuis la trésorerie, fiche de paie ; messages WhatsApp préremplis (remerciement, relance, devis, appareil prêt, venue de l'équipe) avec historique sur la fiche client
- [x] **Phase 3c — Site raymultitech.com** : connecteur PHP à déposer sur l'hébergement ; catalogue, photos, prix et disponibilité publiés automatiquement, vérification de garantie en ligne, demandes de devis du site transformées en devis en un clic
