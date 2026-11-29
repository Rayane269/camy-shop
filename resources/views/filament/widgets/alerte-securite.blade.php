<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-shield-exclamation" icon-color="danger" heading="Mots de passe d'installation encore actifs">
        <p class="text-sm">
            Ces comptes utilisent toujours le mot de passe d'origine :
            <b>{{ implode(', ', \App\Filament\Widgets\AlerteSecurite::comptesParDefaut()) }}</b>.
            Changez-les (Administration › Utilisateurs) avant d'ouvrir l'accès par internet :
            ils seront refusés à distance (Tailscale) tant qu'ils ne sont pas changés.
        </p>
    </x-filament::section>
</x-filament-widgets::widget>
