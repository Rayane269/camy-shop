/**
 * Douchette code-barre « globale ».
 * Une douchette tape très vite (< 35 ms entre deux caractères) puis Entrée.
 * Si le curseur n'est pas dans un champ, on capte ces frappes et on envoie le code
 * au composant Livewire qui a l'attribut data-douchette (méthode "scanner").
 */
export function brancherDouchette() {
    let tampon = '';
    let dernier = 0;

    document.addEventListener('keydown', (e) => {
        const cible = document.querySelector('[data-douchette]');
        if (!cible) return;

        const actif = document.activeElement;
        const dansUnChamp = actif && (['INPUT', 'TEXTAREA', 'SELECT'].includes(actif.tagName) || actif.isContentEditable);
        if (dansUnChamp) return; // le champ gère lui-même la saisie (wire:keydown.enter)

        const maintenant = Date.now();
        if (maintenant - dernier > 60) tampon = '';
        dernier = maintenant;

        if (e.key === 'Enter') {
            if (tampon.length >= 3) {
                e.preventDefault();
                const composant = Livewire.find(cible.closest('[wire\\:id]').getAttribute('wire:id'));
                composant?.call(cible.dataset.douchette || 'scanner', tampon);
            }
            tampon = '';
            return;
        }

        if (e.key.length === 1) tampon += e.key;
    }, true);
}
