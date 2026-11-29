# Périphériques de la caisse — poste Debian (192.168.8.102)

Petit service Python (Flask + waitress) qui tourne sur le poste Debian de la caisse et pilote :

- l'**imprimante de tickets** 80 mm sur `/dev/lp0` (le ticket ESC/POS est préparé par l'application, ce service l'écrit tel quel) ;
- le **tiroir-caisse** branché sur l'imprimante (prise RJ11 « DK ») ;
- l'**afficheur client** (écran VFD / LCD 2 lignes × 20 caractères, en série ou USB) : dernier article scanné, total, monnaie, « Merci ».

```
 PC serveur Windows (Docker)                      Poste caisse Debian
 Camy Gestion  http://192.168.8.111:8000  ──────▶  camy-peripheriques :5000
   ticket (octets ESC/POS)   POST /imprimer        ├─ /dev/lp0      imprimante + tiroir
   panier (JSON)             POST /afficher        └─ /dev/ttyUSB0  afficheur client
```

Le navigateur de la caisse n'appelle jamais directement la Debian : c'est le serveur qui relaie (la clé reste sur le serveur).
Si la Debian ne répond pas, le ticket s'imprime par le navigateur et la vente continue.

## Installation (une fois)

Sur la Debian, récupérer le dossier `peripheriques/` du projet (clé USB, `git clone` ou `scp`), puis :

```bash
cd peripheriques
sudo ./installer.sh
```

Le script installe Python, crée l'utilisateur système `camy` (groupes `lp` et `dialout`), copie le programme dans
`/opt/camy-peripheriques`, crée `/etc/camy-peripheriques.env` avec une **clé aléatoire**, et démarre le service
`camy-peripheriques` (relancé automatiquement au démarrage et en cas d'erreur).

Recopier la clé affichée dans le `.env` du serveur Windows :

```
IMPRIMANTE_MODE=debian
AFFICHEUR_MODE=debian
PERIPHERIQUES_URL=http://192.168.8.102:5000
PERIPHERIQUES_CLE=la-clé-affichée
```

puis `docker compose up -d` sur le serveur. Dans l'application : **Administration › Périphériques de caisse ›
Vérifier le poste Debian**, puis **Imprimer une page de test**.

## Identifier et régler l'afficheur client

1. Débrancher / rebrancher l'afficheur, puis lister les ports :

   ```bash
   sudo ./detecter-afficheur.sh
   ```

   Un adaptateur USB-série apparaît en `/dev/ttyUSB0` (puces CH340, PL2303, FTDI, CP210x), un afficheur USB « natif »
   en `/dev/ttyACM0`, un vrai port série de la carte mère en `/dev/ttyS0`. Le lien stable `/dev/serial/by-id/…` est
   préférable (il ne change pas si on branche une autre clé USB).

2. Essayer les trois formats sur ce port (9600 bauds d'abord) :

   ```bash
   sudo ./detecter-afficheur.sh /dev/ttyUSB0 9600
   ```

   Équivalent à la main, pour comprendre :

   ```bash
   sudo stty -F /dev/ttyUSB0 9600 cs8 -cstopb -parenb raw -echo
   printf '\x0cBONJOUR CAMY' | sudo tee /dev/ttyUSB0 > /dev/null
   ```

3. Reporter le résultat dans `/etc/camy-peripheriques.env` :

   ```
   CAMY_AFFICHEUR_PORT=/dev/serial/by-id/usb-1a86_USB_Serial-if00-port0
   CAMY_AFFICHEUR_VITESSE=9600
   CAMY_AFFICHEUR_PROTOCOLE=epson      # epson | cd5220 | brut
   ```

   puis `sudo systemctl restart camy-peripheriques`.

   Rien ne s'affiche ou des caractères bizarres : changer la vitesse (2400, 4800, 19200 — souvent indiquée par les
   micro-interrupteurs sous l'afficheur) ou le protocole. Essai sans le service :
   `/opt/camy-peripheriques/venv/bin/python /opt/camy-peripheriques/afficheur.py --port /dev/ttyUSB0 --protocole cd5220`.

## Imprimante

- Vérifier qu'elle est vue : `ls -l /dev/lp0 /dev/usb/lp*`. Si elle apparaît en `/dev/usb/lp0`, mettre
  `CAMY_IMPRIMANTE=/dev/usb/lp0`.
- Test direct : `echo -e "TEST CAMY\n\n\n\x1dVA\x03" | sudo tee /dev/lp0 > /dev/null`.

## Commandes utiles

```bash
sudo systemctl status camy-peripheriques     # état
sudo journalctl -u camy-peripheriques -f      # journal en direct
sudo systemctl restart camy-peripheriques     # après une modification de /etc/camy-peripheriques.env
curl -H "X-Cle: $(sudo grep ^CAMY_CLE /etc/camy-peripheriques.env | cut -d= -f2)" http://localhost:5000/sante
```

Pare-feu (si `ufw` est actif) : `sudo ufw allow from 192.168.8.111 to any port 5000 proto tcp`.

Mise à jour : récupérer la nouvelle version du dossier et relancer `sudo ./installer.sh` (les réglages sont conservés).

## API

Toutes les routes exigent l'en-tête `X-Cle` (valeur de `CAMY_CLE`).

| Route | Corps | Effet |
|---|---|---|
| `GET /sante` | — | état de l'imprimante, de l'afficheur, ports détectés |
| `POST /imprimer` | octets ESC/POS (`application/octet-stream`), ou JSON `{"contenu": "texte"}` / `{"base64": "..."}`, ou formulaire `contenu` | écrit sur l'imprimante |
| `POST /tiroir` | — | ouvre le tiroir-caisse |
| `POST /afficher` | JSON `{"ligne1": "...", "ligne2": "..."}` ou l'état de la caisse `{"statut": "vente", "lignes": [...], "total": ...}` | met à jour l'afficheur |
| `POST /effacer` | — | efface l'afficheur |

Tests : `python3 -m unittest -v test_peripheriques` (depuis ce dossier, avec `pip install -r requirements.txt`).
