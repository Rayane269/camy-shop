<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-shield-exclamation" icon-color="danger" heading="Mots de passe d'installation encore actifs">
        <p class="text-sm">
            Ces comptes utilisent toujours le mot de passe d'origine :
            <b>{{ implode(', ', \App\Filament\Widgets\AlerteSecurite::comptesParDefaut()) }}</b>.
            N'importe qui connaissant ces mots de passe pourrait entrer : changez-les dès maintenant
            (Administration › Utilisateurs, ou « Mon mot de passe » pour la caisse).
        </p>
    </x-filament::section>
</x-filament-widgets::widget>
