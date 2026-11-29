@php
    $mode = config('imprimante.mode');
    $modes = [
        'navigateur' => 'Navigateur (fenêtre d\'impression)',
        'reseau' => 'Réseau (carte Ethernet UB-E02/E03, port '.config('imprimante.port').')',
        'usb' => 'USB sur le serveur Linux',
        'cups' => 'Imprimante CUPS',
        'windows' => 'Imprimante partagée Windows',
        'fichier' => 'Fichier (tests)',
    ];
@endphp
<x-filament-panels::page>
    <x-filament::section heading="Configuration actuelle">
        <dl class="grid gap-4 sm:grid-cols-2">
            <div><dt class="text-sm text-gray-500">Modèle</dt><dd class="font-semibold">Epson {{ config('imprimante.profil') }} — {{ config('imprimante.colonnes') }} colonnes</dd></div>
            <div><dt class="text-sm text-gray-500">Mode</dt><dd class="font-semibold">{{ $modes[$mode] ?? $mode }}</dd></div>
            <div><dt class="text-sm text-gray-500">Adresse</dt><dd class="font-mono">{{ config('imprimante.adresse') ?: '—' }}</dd></div>
            <div><dt class="text-sm text-gray-500">Tiroir-caisse sur paiement espèces</dt><dd class="font-semibold">{{ config('imprimante.tiroir') ? 'Oui' : 'Non' }}</dd></div>
        </dl>
    </x-filament::section>

    <x-filament::section heading="Comment brancher le TM-T88III" collapsible>
        <div class="space-y-3 text-sm">
            <p>Les réglages se font dans le fichier <code>.env</code> du serveur, puis <code>php artisan config:clear</code>.</p>
            <p><b>Avec une carte réseau</b> (le plus fiable : la caisse et le bureau impriment au même endroit) :<br>
                <code>IMPRIMANTE_MODE=reseau</code> et <code>IMPRIMANTE_ADRESSE=192.168.1.50</code> (l'adresse IP de l'imprimante : maintenir FEED à l'allumage imprime sa configuration).</p>
            <p><b>En USB sur le serveur Linux</b> : <code>IMPRIMANTE_MODE=usb</code> et <code>IMPRIMANTE_ADRESSE=/dev/usb/lp0</code>.</p>
            <p><b>En USB sur un PC Windows</b> : partager l'imprimante (pilote « Generic / Text Only »), puis <code>IMPRIMANTE_MODE=windows</code> et <code>IMPRIMANTE_ADRESSE=smb://NOM-DU-PC/TM-T88III</code>.</p>
            <p><b>Port série</b> (anciens TM-T88III) : passer par un adaptateur USB-série et le mode <code>usb</code> avec <code>/dev/ttyUSB0</code>.</p>
            <p>Le tiroir-caisse se branche sur la prise RJ11 « DK » à l'arrière de l'imprimante.</p>
        </div>
    </x-filament::section>
</x-filament-panels::page>
