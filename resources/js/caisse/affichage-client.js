/**
 * Affichage client sur un DEUXIÈME ÉCRAN branché au PC caisse.
 * La caisse et la fenêtre « affichage client » sont deux onglets/fenêtres du même navigateur :
 * ils communiquent par BroadcastChannel — aucun serveur (Reverb, websocket…) nécessaire.
 */
const CANAL = 'ray-affichage-client';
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
    // Secours : l'écran client relit aussi le localStorage s'il est ouvert après la caisse
    try { localStorage.setItem(CANAL, serialise); } catch { /* ignoré */ }
}

export function ecouterAffichage(rappel) {
    try {
        const sauvegarde = localStorage.getItem(CANAL);
        if (sauvegarde) rappel(JSON.parse(sauvegarde));
    } catch { /* ignoré */ }
    ouvrir()?.addEventListener('message', (e) => rappel(e.data));
}
