#!/bin/bash
# Aide à trouver le port de l'afficheur client et à le tester SANS l'application.
# Usage : sudo ./detecter-afficheur.sh            (liste les ports et les derniers messages du noyau)
#         sudo ./detecter-afficheur.sh /dev/ttyUSB0 9600   (envoie « TEST CAMY » au format brut puis Epson et CD5220)
set -u

PORT="${1:-}"
VITESSE="${2:-9600}"

if [ -z "$PORT" ]; then
  echo "== Ports série / USB présents =="
  ls -l /dev/serial/by-id/ 2>/dev/null || echo "(pas de /dev/serial/by-id)"
  ls -l /dev/ttyUSB* /dev/ttyACM* 2>/dev/null || echo "(aucun /dev/ttyUSB* ni /dev/ttyACM*)"
  ls -l /dev/ttyS0 /dev/ttyS1 2>/dev/null
  echo
  echo "== Ce que le noyau a vu au branchement (débranchez / rebranchez l'afficheur puis relancez) =="
  dmesg 2>/dev/null | grep -iE "tty|usb.*serial|cp210|ch34|pl2303|ftdi|cdc_acm" | tail -n 15
  echo
  echo "Ensuite : sudo $0 /dev/ttyUSB0 9600"
  exit 0
fi

if [ ! -e "$PORT" ]; then
  echo "$PORT n'existe pas." >&2
  exit 1
fi

echo "Réglage de $PORT à $VITESSE bauds, 8 bits, sans parité, 1 stop…"
stty -F "$PORT" "$VITESSE" cs8 -cstopb -parenb -ixon -crtscts raw -echo

echo "1) Format brut (effacer + texte)"
printf '\x0cTEST CAMY BRUT      LIGNE 2 BRUT        ' > "$PORT"; sleep 2
echo "2) Format Epson ESC/POS"
printf '\x1b@\x0c\x1f$\x01\x01TEST CAMY EPSON     \x1f$\x01\x02LIGNE 2 EPSON       ' > "$PORT"; sleep 2
echo "3) Format CD5220"
printf '\x1b@\x0c\x1bQATEST CAMY CD5220    \r\x1bQBLIGNE 2 CD5220      \r' > "$PORT"; sleep 1

echo
echo "Quel texte s'est affiché proprement ? Reportez-le dans /etc/camy-peripheriques.env :"
echo "  CAMY_AFFICHEUR_PORT=$PORT   (ou mieux, le lien stable de /dev/serial/by-id/…)"
echo "  CAMY_AFFICHEUR_VITESSE=$VITESSE"
echo "  CAMY_AFFICHEUR_PROTOCOLE=brut | epson | cd5220"
echo "Rien ou des caractères bizarres ? Réessayez avec 2400, 4800 ou 19200 bauds (voir les micro-interrupteurs de l'afficheur)."
echo "Puis : sudo systemctl restart camy-peripheriques"
