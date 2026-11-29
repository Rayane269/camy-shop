<?php

namespace App\Providers\Filament;

use App\Filament\AvatarProviders\InitialesAvatarProvider;
use App\Http\Middleware\CaissierHorsAdmin;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            // Pas de ->login() : la connexion se fait sur /connexion, commune aux deux espaces
            ->profile(isSimple: false)
            ->brandName('Librairie Camy')
            ->brandLogo(asset('images/logo-icone.png'))
            ->brandLogoHeight('2.5rem')
            ->favicon(asset('favicon.png'))
            ->colors([
                'primary' => Color::hex('#254a85'), // bleu marine du logo Camy
                'warning' => Color::hex('#ca9853'), // doré du logo
                'gray' => Color::Slate,
            ])
            ->defaultAvatarProvider(InitialesAvatarProvider::class) // pas d'appel internet
            ->spa()
            ->sidebarCollapsibleOnDesktop()
            ->globalSearchKeyBindings(['ctrl+k', 'command+k'])
            ->navigationGroups([
                NavigationGroup::make('Ventes'),
                NavigationGroup::make('Trésorerie'),
                NavigationGroup::make('Écoles et listes'),
                NavigationGroup::make('Catalogue'),
                NavigationGroup::make('Stock'),
                NavigationGroup::make('Achats'),
                NavigationGroup::make('Personnel'),
                NavigationGroup::make('Administration')->collapsed(),
            ])
            ->navigationItems([
                NavigationItem::make('Espace caisse')
                    ->url(fn () => route('caisse.accueil'))
                    ->icon(Heroicon::OutlinedShoppingCart)
                    ->group('Ventes')
                    ->sort(0)
                    ->visible(fn () => auth()->user()?->peutEncaisser()),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                CaissierHorsAdmin::class, // un caissier qui tape /admin retourne à son espace
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
