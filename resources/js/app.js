import './bootstrap';
import { brancherDouchette } from './caisse/douchette';
import { bip } from './caisse/bip';
import { publierAffichage, ecouterAffichage } from './caisse/affichage-client';
import { imprimer } from './caisse/impression';

window.CamyCaisse = { bip, publierAffichage, ecouterAffichage, imprimer };

/** Exécute fn quand Livewire est prêt, que ce script arrive avant ou après lui. */
function quandLivewirePret(fn) {
    if (window.Livewire?.hook) fn(window.Livewire);
    else document.addEventListener('livewire:init', () => fn(window.Livewire), { once: true });
}

/** L'écran de vente publie l'état du panier pour l'affichage client (deuxième écran). */
function publierEtatPanier() {
    const el = document.getElementById('etat-affichage');
    if (el) publierAffichage(JSON.parse(el.dataset.etat || '{}'));
}

quandLivewirePret((Livewire) => {
    // Bips envoyés par le serveur (scan OK / produit introuvable)
    Livewire.on('bip', ({ type }) => bip(type));
    // Impression du ticket dans une iframe cachée
    Livewire.on('imprimer', ({ url }) => imprimer(url));
    // Après chaque échange avec le serveur, on republie le panier
    Livewire.hook('commit', ({ succeed }) => succeed(() => setTimeout(publierEtatPanier, 0)));
});

document.addEventListener('DOMContentLoaded', publierEtatPanier);
document.addEventListener('livewire:navigated', publierEtatPanier);

// La douchette fonctionne partout sur l'écran de vente, même sans cliquer dans un champ
brancherDouchette();
