"""
Camy — service des périphériques du poste de caisse Debian (192.168.8.102).

Il reçoit les ordres de l'application Camy Gestion (serveur Windows / Docker) et pilote :
  - l'imprimante de tickets thermique 80 mm sur /dev/lp0 (octets ESC/POS déjà préparés par l'application) ;
  - le tiroir-caisse branché sur l'imprimante ;
  - l'afficheur client (VFD / LCD 2 × 20) en série ou USB.

Routes (toutes protégées par l'en-tête X-Cle si CAMY_CLE est défini) :
  GET  /sante      état de l'imprimante et de l'afficheur
  POST /imprimer   corps = octets ESC/POS (ou JSON {"contenu": "..."} / formulaire « contenu » : texte brut)
  POST /tiroir     ouvre le tiroir-caisse
  POST /afficher   JSON {"ligne1": "...", "ligne2": "..."} ou l'état de la caisse {"statut": "vente", ...}
  POST /effacer    efface l'afficheur

Configuration : variables d'environnement (voir camy-peripheriques.env.exemple).
"""
from __future__ import annotations

import base64
import hmac
import logging
import os
import threading

from flask import Flask, jsonify, request

from afficheur import Afficheur, lignes_depuis_etat, ports_candidats

journal = logging.getLogger("camy-peripheriques")

TIROIR = b"\x1bp\x00\x19\xfa"  # ESC p 0 25 250 : impulsion sur la broche 2 du connecteur DK


def creer_app(config: dict | None = None) -> Flask:
    app = Flask(__name__)
    env = os.environ
    app.config.update(
        CLE=env.get("CAMY_CLE", ""),
        IMPRIMANTE=env.get("CAMY_IMPRIMANTE", "/dev/lp0"),
        AFFICHEUR_PORT=env.get("CAMY_AFFICHEUR_PORT", "auto"),
        AFFICHEUR_VITESSE=int(env.get("CAMY_AFFICHEUR_VITESSE", 9600)),
        AFFICHEUR_PROTOCOLE=env.get("CAMY_AFFICHEUR_PROTOCOLE", "epson"),
        AFFICHEUR_COLONNES=int(env.get("CAMY_AFFICHEUR_COLONNES", 20)),
        AFFICHEUR_ACTIF=env.get("CAMY_AFFICHEUR_ACTIF", "1") not in ("0", "non", "false", ""),
        BOUTIQUE=env.get("CAMY_BOUTIQUE", "LIBRAIRIE CAMY"),
        TAILLE_MAX=int(env.get("CAMY_TAILLE_MAX", 2 * 1024 * 1024)),
    )
    if config:
        app.config.update(config)
    app.config["MAX_CONTENT_LENGTH"] = app.config["TAILLE_MAX"]

    afficheur = Afficheur(
        app.config["AFFICHEUR_PORT"], app.config["AFFICHEUR_VITESSE"],
        app.config["AFFICHEUR_PROTOCOLE"], app.config["AFFICHEUR_COLONNES"],
    )
    verrou_imprimante = threading.Lock()  # deux tickets ne se mélangent jamais sur le papier

    # ------------------------------------------------------------------ sécurité
    @app.before_request
    def verifier_cle():
        cle = app.config["CLE"]
        if cle and not hmac.compare_digest(request.headers.get("X-Cle", ""), cle):
            return jsonify(ok=False, erreur="Clé invalide (X-Cle) : vérifiez PERIPHERIQUES_CLE dans le .env de l'application."), 401
        return None

    def ecrire_imprimante(donnees: bytes) -> None:
        chemin = app.config["IMPRIMANTE"]
        if chemin.startswith("/dev/") and not os.path.exists(chemin):
            raise OSError(f"Imprimante introuvable ({chemin}) : est-elle allumée et branchée ? « ls /dev/lp* /dev/usb/lp* »")
        with verrou_imprimante, open(chemin, "ab" if not chemin.startswith("/dev/") else "wb") as f:
            f.write(donnees)
            f.flush()

    def lire_contenu() -> bytes:
        """Octets bruts (application Camy) ; JSON ou formulaire pour les anciens appels (texte brut / base64)."""
        if request.is_json:
            d = request.get_json(silent=True) or {}
            if d.get("base64"):
                return base64.b64decode(d["base64"])
            texte = next((d[k] for k in ("contenu", "ticket", "texte", "data") if isinstance(d.get(k), str)), "")
            return texte.encode("cp437", "replace")
        if request.form:
            texte = next((request.form[k] for k in ("contenu", "ticket", "texte", "data") if k in request.form), "")
            return texte.encode("cp437", "replace")
        return request.get_data()

    # ------------------------------------------------------------------ routes
    @app.get("/sante")
    def sante():
        chemin = app.config["IMPRIMANTE"]
        port = afficheur.port() if app.config["AFFICHEUR_ACTIF"] else None
        return jsonify(
            ok=True,
            imprimante={
                "chemin": chemin,
                "presente": os.path.exists(chemin),
                "ecriture": os.access(chemin, os.W_OK) if os.path.exists(chemin) else False,
            },
            afficheur={
                "actif": app.config["AFFICHEUR_ACTIF"],
                "port": port,
                "present": bool(port and os.path.exists(port)),
                "protocole": app.config["AFFICHEUR_PROTOCOLE"],
                "vitesse": app.config["AFFICHEUR_VITESSE"],
                "ports_detectes": ports_candidats(),
            },
        )

    @app.post("/imprimer")
    def imprimer():
        donnees = lire_contenu()
        if not donnees:
            return jsonify(ok=False, erreur="Ticket vide."), 400
        try:
            ecrire_imprimante(donnees)
        except OSError as e:
            journal.error("Impression impossible : %s", e)
            return jsonify(ok=False, erreur=str(e)), 503
        return jsonify(ok=True, octets=len(donnees))

    @app.post("/tiroir")
    def tiroir():
        try:
            ecrire_imprimante(TIROIR)
        except OSError as e:
            return jsonify(ok=False, erreur=str(e)), 503
        return jsonify(ok=True)

    @app.post("/afficher")
    def afficher():
        if not app.config["AFFICHEUR_ACTIF"]:
            return jsonify(ok=True, ignore="afficheur désactivé")
        d = request.get_json(silent=True) or {}
        if "ligne1" in d or "ligne2" in d:
            haut, bas = str(d.get("ligne1", "")), str(d.get("ligne2", ""))
        else:
            haut, bas = lignes_depuis_etat(d, app.config["AFFICHEUR_COLONNES"], app.config["BOUTIQUE"])
        try:
            afficheur.afficher(haut, bas)
        except OSError as e:
            journal.warning("Afficheur : %s", e)
            return jsonify(ok=False, erreur=str(e)), 503
        return jsonify(ok=True, lignes=[haut, bas])

    @app.post("/effacer")
    def effacer():
        try:
            afficheur.effacer()
        except OSError as e:
            return jsonify(ok=False, erreur=str(e)), 503
        return jsonify(ok=True)

    return app


app = creer_app()

if __name__ == "__main__":  # développement : python3 app.py
    logging.basicConfig(level=logging.INFO)
    app.run(host=os.environ.get("CAMY_ECOUTE", "0.0.0.0"), port=int(os.environ.get("CAMY_PORT", 5000)))
