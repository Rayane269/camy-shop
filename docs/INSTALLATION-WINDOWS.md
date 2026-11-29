# Installation sur le PC serveur Windows (Docker Desktop)

Le PC serveur (192.168.8.111) fait tourner l'application dans Docker : PostgreSQL, l'application web, l'envoi des
emails et la sauvegarde quotidienne. Les postes de la librairie (caisse Debian, bureau) s'y connectent avec un
navigateur. L'imprimante et l'afficheur restent sur le poste Debian (voir `peripheriques/README.md`).

## 1. Prérequis (une fois)

1. **Windows 10/11 64 bits** à jour, avec la virtualisation activée dans le BIOS.
2. **WSL 2** : dans PowerShell en administrateur, `wsl --install`, puis redémarrer.
3. **Docker Desktop** : <https://www.docker.com/products/docker-desktop/>. Dans *Settings › General*, cocher
   **Start Docker Desktop when you sign in** (l'application redémarre seule après une coupure de courant).
4. **Git** : <https://git-scm.com/download/win> (options par défaut : les fins de ligne sont gérées par le projet).

> Le PC serveur doit avoir une **adresse IP fixe** (192.168.8.111) : à réserver dans la box / le routeur, ou à fixer
> dans *Paramètres › Réseau › Ethernet › Attribution d'adresse IP : Manuelle*.

## 2. Installer l'application

Dans PowerShell :

```powershell
cd C:\
git clone https://github.com/Rayane269/camy-shop.git
cd camy-shop
copy .env.example .env
notepad .env
```

Dans `.env`, vérifier les coordonnées de la librairie (`BOUTIQUE_*`), et changer `DB_PASSWORD`. Puis générer la clé :

```powershell
docker compose run --rm --entrypoint "php artisan key:generate --show" app
```

Copier la valeur affichée (`base64:...`) sur la ligne `APP_KEY=` du `.env`, puis lancer :

```powershell
docker compose up -d --build
```

La première fois, la construction prend quelques minutes. Ouvrir <http://localhost:8000> : comptes par défaut
`admin@camy.km` / `admin1234` et `caisse@camy.km` / `caisse1234` — **à changer immédiatement**.

## 3. Ouvrir l'accès aux autres postes

Autoriser le port 8000 dans le pare-feu Windows (PowerShell administrateur) :

```powershell
New-NetFirewallRule -DisplayName "Camy Gestion" -Direction Inbound -Protocol TCP -LocalPort 8000 -Action Allow -Profile Private
```

(Le réseau de la librairie doit être déclaré « Privé » dans les paramètres Windows.)
Depuis le poste caisse : <http://192.168.8.111:8000>.

## 4. Imprimante et afficheur (poste Debian)

Installer le service sur la Debian (`peripheriques/README.md`), puis dans le `.env` du serveur :

```
IMPRIMANTE_MODE=debian
AFFICHEUR_MODE=debian
PERIPHERIQUES_URL=http://192.168.8.102:5000
PERIPHERIQUES_CLE=la-clé-donnée-par-installer.sh
```

et `docker compose up -d`. Vérifier dans **Administration › Périphériques de caisse**.

Sur le poste caisse, lancer Chromium en plein écran : `chromium --kiosk http://192.168.8.111:8000`.

## 5. Au quotidien

| Action | Commande (dans `C:\camy-shop`) |
|---|---|
| Voir si tout tourne | `docker compose ps` |
| Journal de l'application | `docker compose logs -f app` |
| Mettre à jour | `git pull` puis `docker compose up -d --build` |
| Arrêter / relancer | `docker compose stop` / `docker compose up -d` |

**Sauvegardes** : une sauvegarde de la base est écrite chaque jour dans `C:\camy-shop\backups` (30 dernières
gardées). Copier ce dossier chaque semaine sur une clé USB ou un disque externe.
Restauration :

```powershell
docker compose cp backups\camy_AAAAMMJJ_HHMM.dump db:/tmp/sauvegarde.dump
docker compose exec db pg_restore -U camy -d camy --clean /tmp/sauvegarde.dump
```

**Emails de clôture** : renseigner `BOUTIQUE_EMAIL_RAPPORT` et les réglages `MAIL_*` (ex. Yahoo :
`MAIL_HOST=smtp.mail.yahoo.com`, `MAIL_PORT=587`, `MAIL_USERNAME=librairiecamy@yahoo.fr`, mot de passe
d'application). Sans internet, l'email part dès que la connexion revient.
