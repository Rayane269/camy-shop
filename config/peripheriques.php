<?php

/*
| Poste Debian de la caisse (192.168.8.102) : il porte l'imprimante thermique (/dev/lp0)
| et l'afficheur client (écran VFD/LCD en série ou USB). Le petit service du dossier
| « peripheriques/ » (Flask, port 5000) reçoit les ordres de l'application.
|
|   PERIPHERIQUES_URL      — http://192.168.8.102:5000
|   PERIPHERIQUES_CLE      — clé partagée (la même dans /etc/camy-peripheriques.env sur la Debian)
|   AFFICHEUR_MODE         — aucun | debian (afficheur client branché sur la Debian) | navigateur (2e écran)
*/
return [
    'url' => env('PERIPHERIQUES_URL', ''),
    'cle' => env('PERIPHERIQUES_CLE', ''),
    'afficheur' => env('AFFICHEUR_MODE', 'navigateur'),
    // Adresse vue par le NAVIGATEUR de la caisse (souvent la même) : l'afficheur est piloté depuis la page de vente
    'url_navigateur' => env('PERIPHERIQUES_URL_NAVIGATEUR', env('PERIPHERIQUES_URL', '')),
];
