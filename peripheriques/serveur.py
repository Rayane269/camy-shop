"""Lancement en production (service systemd) avec waitress : python3 serveur.py"""
import logging
import os

from waitress import serve

from app import app

if __name__ == "__main__":
    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
    serve(app, host=os.environ.get("CAMY_ECOUTE", "0.0.0.0"), port=int(os.environ.get("CAMY_PORT", 5000)), threads=4)
