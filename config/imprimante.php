<?php

/*
| Imprimante de tickets thermique 80 mm (ESC/POS, ex. Epson TM-T88III).
|
| IMPRIMANTE_MODE :
|   navigateur  — impression par le navigateur (fenêtre d'impression), par défaut
|   debian      — CHEZ CAMY : imprimante sur /dev/lp0 du poste Debian de la caisse, via le service
|                 « peripheriques » (dossier peripheriques/). Régler PERIPHERIQUES_URL et PERIPHERIQUES_CLE.
|   reseau      — imprimante avec carte réseau (UB-E02/E03) : IMPRIMANTE_ADRESSE=192.168.1.50 (port 9100)
|   usb         — branchée en USB sur le serveur Linux : IMPRIMANTE_ADRESSE=/dev/usb/lp0
|   cups        — déclarée dans CUPS (Linux/Mac) : IMPRIMANTE_ADRESSE=TM-T88III (nom de l'imprimante)
|   windows     — partagée sous Windows : IMPRIMANTE_ADRESSE=smb://PC-CAISSE/TM-T88III
|   fichier     — écrit dans un fichier (tests) : IMPRIMANTE_ADRESSE=/chemin/ticket.bin
*/
return [
    'mode' => env('IMPRIMANTE_MODE', 'navigateur'),
    'adresse' => env('IMPRIMANTE_ADRESSE'),
    'port' => (int) env('IMPRIMANTE_PORT', 9100),
    'profil' => env('IMPRIMANTE_PROFIL', 'TM-T88III'),
    'colonnes' => (int) env('IMPRIMANTE_COLONNES', 42),        // police A sur papier 80 mm
    'tiroir' => (bool) env('IMPRIMANTE_TIROIR', true),        // ouvrir le tiroir-caisse sur paiement en espèces
    'logo' => (bool) env('IMPRIMANTE_LOGO', true),            // imprimer le logo en haut du ticket
    'delai' => (int) env('IMPRIMANTE_DELAI', 5),              // secondes avant d'abandonner (réseau)
];
