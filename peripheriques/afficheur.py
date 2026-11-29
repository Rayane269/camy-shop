"""
Afficheur client (écran VFD / LCD 2 lignes × 20 caractères) branché en série ou USB sur le poste Debian.

Protocoles pris en charge (réglage CAMY_AFFICHEUR_PROTOCOLE) :
  - epson   : commandes ESC/POS des afficheurs Epson DM-D et de la plupart des afficheurs « POS VFD »
  - cd5220  : jeu de commandes CD5220 (très répandu sur les afficheurs génériques chinois)
  - brut    : écrit simplement 40 caractères (efface l'écran avec 0x0C) — LCD très simples
  - fichier : écrit dans un fichier (tests, ou pour voir ce qui serait envoyé)

Essai en ligne de commande, sans l'application :
  python3 afficheur.py --port /dev/ttyUSB0 --protocole epson "BONJOUR" "LIBRAIRIE CAMY"
  python3 afficheur.py --lister
"""
from __future__ import annotations

import argparse
import glob
import os
import threading
import unicodedata

try:  # pyserial est optionnel pour les tests (protocole « fichier »)
    import serial  # type: ignore
except ImportError:  # pragma: no cover
    serial = None

ESC, US = b"\x1b", b"\x1f"


def ascii_afficheur(texte: str) -> str:
    """Les afficheurs n'ont pas les accents : « Élève été » → « Eleve ete »."""
    texte = str(texte).translate(str.maketrans({"—": "-", "–": "-", "’": "'", "«": '"', "»": '"', "\u202f": " ", "\u00a0": " ", "×": "x"}))
    texte = unicodedata.normalize("NFKD", texte)
    texte = texte.encode("ascii", "ignore").decode("ascii")
    return "".join(c if 32 <= ord(c) < 127 else " " for c in texte)


def kmf(valeur) -> str:
    try:
        n = int(round(float(valeur or 0)))
    except (TypeError, ValueError):
        n = 0
    return f"{n:,}".replace(",", " ")


def ligne(gauche: str, droite: str = "", largeur: int = 20) -> str:
    """« Gauche ....... droite » sur la largeur de l'afficheur."""
    gauche, droite = ascii_afficheur(gauche), ascii_afficheur(droite)
    if not droite:
        return gauche[:largeur].ljust(largeur)
    place = max(0, largeur - len(droite) - 1)
    return (gauche[:place].ljust(place) + " " + droite)[-largeur:].rjust(largeur)


def lignes_depuis_etat(etat: dict, largeur: int = 20, boutique: str = "LIBRAIRIE CAMY") -> tuple[str, str]:
    """
    Traduit l'état de la caisse (envoyé par l'application à chaque scan) en deux lignes :
      accueil → nom de la boutique / Bienvenue - Karibu
      vente   → dernier article et son prix / TOTAL
      merci   → MERCI - MARAHABA / monnaie rendue ou total payé
    """
    statut = (etat or {}).get("statut", "accueil")
    if statut == "vente":
        lignes = etat.get("lignes") or []
        derniere = etat.get("derniere")
        article = next((l for l in reversed(lignes) if l.get("nom") == derniere), lignes[-1] if lignes else None)
        if article:
            qte = float(article.get("quantite") or 1)
            prefixe = "" if qte == 1 else (f"{qte:g}x").replace(".", ",")
            haut = ligne(f"{prefixe}{article.get('nom', '')}", kmf(article.get("total")), largeur)
        else:
            haut = ligne("", "", largeur)
        rendu = float(etat.get("rendu") or 0)
        bas = ligne("RENDU", kmf(rendu), largeur) if rendu > 0 else ligne("TOTAL KMF", kmf(etat.get("total")), largeur)
        return haut, bas
    if statut == "merci":
        rendu = float(etat.get("rendu") or 0)
        bas = ligne("MONNAIE", kmf(rendu), largeur) if rendu > 0 else ligne("PAYE KMF", kmf(etat.get("total")), largeur)
        return ascii_afficheur("MERCI - MARAHABA !").center(largeur)[:largeur], bas
    return ascii_afficheur(boutique).center(largeur)[:largeur], ascii_afficheur("Bienvenue - Karibu").center(largeur)[:largeur]


def ports_candidats() -> list[str]:
    """Ports où se trouve probablement l'afficheur, du plus au moins probable."""
    ports = sorted(glob.glob("/dev/serial/by-id/*")) + sorted(glob.glob("/dev/ttyUSB*")) + sorted(glob.glob("/dev/ttyACM*"))
    ports += [p for p in ("/dev/ttyS0", "/dev/ttyS1") if os.path.exists(p)]
    return ports


class Afficheur:
    def __init__(self, port: str = "auto", vitesse: int = 9600, protocole: str = "epson", colonnes: int = 20):
        self.port_demande = port or "auto"
        self.vitesse = int(vitesse)
        self.protocole = protocole
        self.colonnes = int(colonnes)
        self._verrou = threading.Lock()
        self._dernier: tuple[str, str] | None = None

    # ------------------------------------------------------------------ commandes
    def trame(self, haut: str, bas: str) -> bytes:
        haut = ascii_afficheur(haut)[: self.colonnes].ljust(self.colonnes).encode("ascii")
        bas = ascii_afficheur(bas)[: self.colonnes].ljust(self.colonnes).encode("ascii")
        if self.protocole == "cd5220":
            return ESC + b"@" + b"\x0c" + ESC + b"QA" + haut + b"\r" + ESC + b"QB" + bas + b"\r"
        if self.protocole in ("brut", "fichier"):
            return b"\x0c" + haut + bas
        # epson : init, effacer, curseur ligne 1 / ligne 2 (US $ x y)
        return ESC + b"@" + b"\x0c" + US + b"$\x01\x01" + haut + US + b"$\x01\x02" + bas

    def port(self) -> str | None:
        if self.port_demande != "auto":
            return self.port_demande
        candidats = ports_candidats()
        return candidats[0] if candidats else None

    def afficher(self, haut: str, bas: str = "") -> None:
        donnees = self.trame(haut, bas)
        with self._verrou:
            if self._dernier == (haut, bas):
                return  # rien n'a changé : on évite de faire clignoter l'écran
            self._ecrire(donnees)
            self._dernier = (haut, bas)

    def effacer(self) -> None:
        with self._verrou:
            self._ecrire(b"\x0c")
            self._dernier = None

    def _ecrire(self, donnees: bytes) -> None:
        port = self.port()
        if not port:
            raise OSError("Aucun afficheur trouvé (ni /dev/ttyUSB*, ni /dev/ttyACM*). Vérifiez le câble, ou réglez CAMY_AFFICHEUR_PORT.")
        if self.protocole == "fichier" or not port.startswith("/dev/"):
            with open(port, "ab") as f:
                f.write(donnees)
            return
        if serial is None:
            raise OSError("Le module pyserial n'est pas installé (pip install pyserial).")
        with serial.Serial(port, self.vitesse, timeout=1, write_timeout=2) as s:
            s.write(donnees)
            s.flush()


def main() -> None:
    p = argparse.ArgumentParser(description="Essai de l'afficheur client Camy")
    p.add_argument("--port", default=os.environ.get("CAMY_AFFICHEUR_PORT", "auto"))
    p.add_argument("--vitesse", type=int, default=int(os.environ.get("CAMY_AFFICHEUR_VITESSE", 9600)))
    p.add_argument("--protocole", default=os.environ.get("CAMY_AFFICHEUR_PROTOCOLE", "epson"), choices=["epson", "cd5220", "brut", "fichier"])
    p.add_argument("--colonnes", type=int, default=int(os.environ.get("CAMY_AFFICHEUR_COLONNES", 20)))
    p.add_argument("--lister", action="store_true", help="lister les ports possibles")
    p.add_argument("haut", nargs="?", default="LIBRAIRIE CAMY")
    p.add_argument("bas", nargs="?", default="Bienvenue - Karibu")
    a = p.parse_args()
    if a.lister:
        print("\n".join(ports_candidats()) or "Aucun port série/USB trouvé.")
        return
    aff = Afficheur(a.port, a.vitesse, a.protocole, a.colonnes)
    print(f"Port : {aff.port()}  vitesse : {a.vitesse}  protocole : {a.protocole}")
    aff.afficher(a.haut, a.bas)
    print("Envoyé. Rien ne s'affiche ? Essayez un autre --protocole ou --vitesse (2400, 4800, 19200).")


if __name__ == "__main__":
    main()
