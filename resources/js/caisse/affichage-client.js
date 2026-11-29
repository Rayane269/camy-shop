/**
 * Affichage client :
 *  - sur un DEUXIÈME ÉCRAN branché au PC caisse : la caisse et la fenêtre « affichage client » sont deux
 *    onglets du même navigateur, ils communiquent par BroadcastChannel (aucun serveur nécessaire) ;
 *  - sur l'AFFICHEUR VFD/LCD du poste Debian (AFFICHEUR_MODE=debian) : l'état est envoyé au serveur,
 *    qui le relaie au service « peripheriques » (balise <meta name="camy-afficheur">).
 */
const CANAL = 'camy-affichage-client';
let canal;
let dernierEtat = null;

function ouvrir() {
    canal ??= 'BroadcastChannel' in window ? new BroadcastChannel(CANAL) : null;
    return canal;
}

export function publierAffichage(etat) {
    const serialise = JSON.stringify(etat);
    if (serialise === dernierEtat) return;
    dernierEtat = serialise;
    ouvrir()?.postMessage(etat);
    envoyerAuPosteDebian(serialise);
    // Secours : l'écran client relit aussi le localStorage s'il est ouvert après la caisse
    try { localStorage.setItem(CANAL, serialise); } catch { /* ignoré */ }
}

/** Envoi non bloquant : si le poste Debian ne répond pas, la vente continue normalement. */
function envoyerAuPosteDebian(corps) {
    const url = document.querySelector('meta[name="camy-afficheur"]')?.content;
    if (!url) return;
    fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
        body: corps,
        keepalive: true,
    }).catch(() => { /* afficheur hors service : ignoré */ });
}

export function ecouterAffichage(rappel) {
    try {
        const sauvegarde = localStorage.getItem(CANAL);
        if (sauvegarde) rappel(JSON.parse(sauvegarde));
    } catch { /* ignoré */ }
    ouvrir()?.addEventListener('message', (e) => rappel(e.data));
}
