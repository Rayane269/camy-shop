@php
    $mode = config('imprimante.mode');
    $modes = [
        'debian' => 'Poste Debian de la caisse (service « peripheriques », /dev/lp0)',
        'navigateur' => 'Navigateur (fenêtre d\'impression)',
        'reseau' => 'Réseau (carte Ethernet, port '.config('imprimante.port').')',
        'usb' => 'USB sur le serveur Linux',
        'cups' => 'Imprimante CUPS',
        'windows' => 'Imprimante partagée Windows',
        'fichier' => 'Fichier (tests)',
    ];
    $afficheurs = ['debian' => 'Afficheur VFD/LCD du poste Debian', 'navigateur' => '2ᵉ écran (fenêtre « affichage client »)', 'aucun' => 'Aucun'];
    $oui = fn ($v) => $v ? '✅ oui' : '❌ non';
@endphp
<x-filament-panels::page>
    <div class="grid gap-6 lg:grid-cols-2">
        <x-filament::section heading="Configuration (.env du serveur)">
            <dl class="grid gap-4 sm:grid-cols-2">
                <div><dt class="text-sm text-gray-500">Impression des tickets</dt><dd class="font-semibold">{{ $modes[$mode] ?? $mode }}</dd></div>
                <div><dt class="text-sm text-gray-500">Afficheur client</dt><dd class="font-semibold">{{ $afficheurs[config('peripheriques.afficheur')] ?? config('peripheriques.afficheur') }}</dd></div>
                <div><dt class="text-sm text-gray-500">Poste Debian</dt><dd class="break-all font-mono">{{ config('peripheriques.url') ?: '—' }}</dd></div>
                <div><dt class="text-sm text-gray-500">Clé partagée</dt><dd class="font-semibold">{{ config('peripheriques.cle') ? 'renseignée' : '⚠ vide' }}</dd></div>
                <div><dt class="text-sm text-gray-500">Papier</dt><dd class="font-semibold">80 mm — {{ config('imprimante.colonnes') }} colonnes</dd></div>
                <div><dt class="text-sm text-gray-500">Tiroir-caisse sur paiement espèces</dt><dd class="font-semibold">{{ config('imprimante.tiroir') ? 'Oui' : 'Non' }}</dd></div>
            </dl>
        </x-filament::section>

        <x-filament::section heading="État du poste Debian">
            @if (! $sante)
                <p class="text-sm text-gray-500">PERIPHERIQUES_URL n'est pas réglé.</p>
            @elseif (! ($sante['ok'] ?? false))
                <p class="font-semibold text-danger-600">Injoignable</p>
                <p class="mt-1 text-sm text-gray-500">{{ $sante['erreur'] ?? '' }}</p>
                <p class="mt-3 text-sm">Sur la Debian : <code>sudo systemctl status camy-peripheriques</code></p>
            @else
                <dl class="grid gap-3 sm:grid-cols-2 text-sm">
                    <div class="break-all"><dt class="text-gray-500">Imprimante {{ $sante['imprimante']['chemin'] ?? '' }}</dt>
                        <dd>branchée : {{ $oui($sante['imprimante']['presente'] ?? false) }} · droit d'écrire : {{ $oui($sante['imprimante']['ecriture'] ?? false) }}</dd></div>
                    <div class="break-all"><dt class="text-gray-500">Afficheur ({{ $sante['afficheur']['protocole'] ?? '' }}, {{ $sante['afficheur']['vitesse'] ?? '' }} bauds)</dt>
                        <dd>port : <code>{{ $sante['afficheur']['port'] ?? '—' }}</code> · présent : {{ $oui($sante['afficheur']['present'] ?? false) }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-gray-500">Ports série / USB détectés</dt>
                        <dd class="font-mono">{{ implode(', ', $sante['afficheur']['ports_detectes'] ?? []) ?: 'aucun' }}</dd></div>
                </dl>
            @endif
        </x-filament::section>
    </div>

    <x-filament::section heading="Installation chez Camy" collapsible collapsed>
        <div class="space-y-3 text-sm">
            <p><b>1. Sur le poste Debian (192.168.8.102)</b> : copier le dossier <code>peripheriques/</code> du projet puis <code>sudo ./installer.sh</code>.
                Le script installe le service, le démarre au boot et affiche la <b>clé</b> à recopier.</p>
            <p><b>2. Sur le serveur (.env)</b> : <code>IMPRIMANTE_MODE=debian</code>, <code>AFFICHEUR_MODE=debian</code>,
                <code>PERIPHERIQUES_URL=http://192.168.8.102:5000</code>, <code>PERIPHERIQUES_CLE=…</code>, puis
                <code>docker compose up -d</code> (ou <code>php artisan config:clear</code> sans Docker).</p>
            <p><b>3. Afficheur client</b> : sur la Debian, <code>sudo ./detecter-afficheur.sh</code> liste les ports ; puis
                <code>sudo ./detecter-afficheur.sh /dev/ttyUSB0 9600</code> essaie les trois formats. Reporter le port, la vitesse et
                le format qui s'affichent proprement dans <code>/etc/camy-peripheriques.env</code>, puis
                <code>sudo systemctl restart camy-peripheriques</code>.</p>
            <p>Si le poste Debian ne répond pas, le ticket s'imprime par le navigateur et la vente continue.</p>
        </div>
    </x-filament::section>
</x-filament-panels::page>
