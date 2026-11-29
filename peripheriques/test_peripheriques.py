"""Tests du service des périphériques : python -m unittest -v (depuis ce dossier)."""
import os
import tempfile
import unittest

from afficheur import Afficheur, ascii_afficheur, ligne, lignes_depuis_etat
from app import creer_app


class TestAfficheur(unittest.TestCase):
    def test_accents_et_largeur(self):
        self.assertEqual(ascii_afficheur("Élève été — 1 250"), "Eleve ete - 1 250")
        self.assertEqual(len(ligne("Cahier 96 pages grands carreaux", "3 200")), 20)
        self.assertTrue(ligne("Cahier", "350").endswith(" 350"))

    def test_lignes_depuis_l_etat_de_la_caisse(self):
        haut, bas = lignes_depuis_etat({"statut": "accueil"})
        self.assertIn("LIBRAIRIE CAMY", haut)
        self.assertIn("Karibu", bas)

        etat = {"statut": "vente", "derniere": "Stylo bleu", "total": 11400, "rendu": 0,
                "lignes": [{"nom": "Maths CM2", "quantite": 1, "total": 7500}, {"nom": "Stylo bleu", "quantite": 4, "total": 400}]}
        haut, bas = lignes_depuis_etat(etat)
        self.assertTrue(haut.startswith("4xStylo bleu"))
        self.assertTrue(haut.endswith("400"))
        self.assertEqual(bas, ligne("TOTAL KMF", "11 400"))

        haut, bas = lignes_depuis_etat({"statut": "merci", "total": 11400, "rendu": 600})
        self.assertIn("MERCI", haut)
        self.assertEqual(bas, ligne("MONNAIE", "600"))

    def test_trames_des_protocoles(self):
        self.assertTrue(Afficheur(protocole="epson").trame("A", "B").startswith(b"\x1b@\x0c\x1f$\x01\x01A"))
        self.assertIn(b"\x1bQB", Afficheur(protocole="cd5220").trame("A", "B"))
        self.assertEqual(len(Afficheur(protocole="brut").trame("A", "B")), 41)


class TestService(unittest.TestCase):
    def setUp(self):
        self.dossier = tempfile.mkdtemp()
        self.imprimante = os.path.join(self.dossier, "lp0.bin")
        self.ecran = os.path.join(self.dossier, "afficheur.bin")
        self.app = creer_app({
            "CLE": "secret", "IMPRIMANTE": self.imprimante,
            "AFFICHEUR_PORT": self.ecran, "AFFICHEUR_PROTOCOLE": "fichier",
        })
        self.client = self.app.test_client()
        self.h = {"X-Cle": "secret"}

    def lire(self, chemin):
        with open(chemin, "rb") as f:
            return f.read()

    def test_la_cle_est_obligatoire(self):
        self.assertEqual(self.client.get("/sante").status_code, 401)
        self.assertEqual(self.client.get("/sante", headers={"X-Cle": "faux"}).status_code, 401)
        self.assertEqual(self.client.get("/sante", headers=self.h).status_code, 200)

    def test_impression_octets_escpos(self):
        ticket = b"\x1b@LIBRAIRIE CAMY\n\x1dVA\x03"
        r = self.client.post("/imprimer", data=ticket, headers={**self.h, "Content-Type": "application/octet-stream"})
        self.assertEqual(r.status_code, 200)
        self.assertEqual(self.lire(self.imprimante), ticket)

    def test_impression_texte_json_ancien_format(self):
        r = self.client.post("/imprimer", json={"contenu": "Ticket test\n"}, headers=self.h)
        self.assertEqual(r.status_code, 200)
        self.assertEqual(self.lire(self.imprimante), b"Ticket test\n")

    def test_tiroir(self):
        self.client.post("/tiroir", headers=self.h)
        self.assertEqual(self.lire(self.imprimante), b"\x1bp\x00\x19\xfa")

    def test_imprimante_absente_message_clair(self):
        app = creer_app({"CLE": "", "IMPRIMANTE": "/dev/lp-absente"})
        r = app.test_client().post("/imprimer", data=b"x")
        self.assertEqual(r.status_code, 503)
        self.assertIn("introuvable", r.get_json()["erreur"])

    def test_afficheur_depuis_l_etat_et_sans_doublon(self):
        etat = {"statut": "vente", "derniere": "Gomme", "total": 50, "lignes": [{"nom": "Gomme", "quantite": 1, "total": 50}]}
        r = self.client.post("/afficher", json=etat, headers=self.h)
        self.assertEqual(r.status_code, 200)
        self.assertEqual(r.get_json()["lignes"][1], ligne("TOTAL KMF", "50"))
        taille = len(self.lire(self.ecran))
        self.client.post("/afficher", json=etat, headers=self.h)          # même état : rien n'est renvoyé
        self.assertEqual(len(self.lire(self.ecran)), taille)
        self.client.post("/afficher", json={"ligne1": "BONJOUR", "ligne2": "CAMY"}, headers=self.h)
        self.assertIn(b"BONJOUR", self.lire(self.ecran))

    def test_sante(self):
        d = self.client.get("/sante", headers=self.h).get_json()
        self.assertFalse(d["imprimante"]["presente"])
        self.assertEqual(d["afficheur"]["protocole"], "fichier")


if __name__ == "__main__":
    unittest.main()
