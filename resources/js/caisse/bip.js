let contexte;

/** Petit bip de caisse : « ok » aigu et court, « erreur » grave et double. */
export function bip(type = 'ok') {
    try {
        contexte ??= new (window.AudioContext || window.webkitAudioContext)();
        const notes = type === 'erreur' ? [[220, 0], [180, 0.16]] : [[1250, 0]];
        for (const [freq, decalage] of notes) {
            const osc = contexte.createOscillator();
            const gain = contexte.createGain();
            osc.type = type === 'erreur' ? 'square' : 'sine';
            osc.frequency.value = freq;
            gain.gain.setValueAtTime(0.08, contexte.currentTime + decalage);
            gain.gain.exponentialRampToValueAtTime(0.0001, contexte.currentTime + decalage + 0.12);
            osc.connect(gain).connect(contexte.destination);
            osc.start(contexte.currentTime + decalage);
            osc.stop(contexte.currentTime + decalage + 0.13);
        }
    } catch {
        /* pas de son disponible : on ignore */
    }
}
