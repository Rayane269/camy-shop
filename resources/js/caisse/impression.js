/** Imprime une page (ticket) via une iframe cachée : pas de nouvel onglet, pas de popup bloquée. */
export function imprimer(url) {
    const iframe = document.createElement('iframe');
    iframe.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0';
    iframe.src = url;
    iframe.onload = () => {
        iframe.contentWindow.focus();
        iframe.contentWindow.print();
        setTimeout(() => iframe.remove(), 60000);
    };
    document.body.appendChild(iframe);
}
