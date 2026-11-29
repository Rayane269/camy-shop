#!/bin/bash
# Installe (ou met à jour) le service des périphériques sur le poste Debian de la caisse.
# Usage, depuis ce dossier :  sudo ./installer.sh
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
  echo "Lancez avec sudo : sudo ./installer.sh" >&2
  exit 1
fi

DOSSIER=/opt/camy-peripheriques
ENVF=/etc/camy-peripheriques.env
SOURCE="$(cd "$(dirname "$0")" && pwd)"

echo "1/5 Paquets système (python3, venv)…"
apt-get update -qq
apt-get install -y -qq python3 python3-venv python3-pip >/dev/null

echo "2/5 Utilisateur « camy » (droits sur l'imprimante : groupe lp, sur l'afficheur : groupe dialout)…"
id camy >/dev/null 2>&1 || useradd --system --home "$DOSSIER" --shell /usr/sbin/nologin camy
usermod -aG lp,dialout camy

echo "3/5 Copie du programme dans $DOSSIER…"
mkdir -p "$DOSSIER"
cp "$SOURCE"/app.py "$SOURCE"/afficheur.py "$SOURCE"/serveur.py "$SOURCE"/requirements.txt "$DOSSIER"/
python3 -m venv "$DOSSIER/venv"
"$DOSSIER/venv/bin/pip" install -q --upgrade pip
"$DOSSIER/venv/bin/pip" install -q -r "$DOSSIER/requirements.txt"
chown -R camy:camy "$DOSSIER"

echo "4/5 Réglages ($ENVF)…"
if [ ! -f "$ENVF" ]; then
  cp "$SOURCE/camy-peripheriques.env.exemple" "$ENVF"
  CLE="$(head -c 24 /dev/urandom | base64 | tr -d '/+=' | head -c 32)"
  sed -i "s/^CAMY_CLE=.*/CAMY_CLE=$CLE/" "$ENVF"
  echo "   Clé créée. À recopier dans le .env du serveur : PERIPHERIQUES_CLE=$CLE"
else
  echo "   $ENVF existe déjà : conservé."
fi
chmod 640 "$ENVF"
chown root:camy "$ENVF"

echo "5/5 Service systemd…"
cp "$SOURCE/camy-peripheriques.service" /etc/systemd/system/
systemctl daemon-reload
systemctl enable --now camy-peripheriques
systemctl restart camy-peripheriques
sleep 2
systemctl --no-pager --lines=5 status camy-peripheriques || true

echo
echo "Terminé. Vérification : curl -H \"X-Cle: \$(sudo grep ^CAMY_CLE $ENVF | cut -d= -f2)\" http://localhost:5000/sante"
echo "Pensez à ouvrir le port 5000 au serveur si un pare-feu est actif (ex. : sudo ufw allow from 192.168.8.111 to any port 5000)."
