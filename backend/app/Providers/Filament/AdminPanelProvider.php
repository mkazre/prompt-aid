<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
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
        // Look (colours, font, stylesheet): App\Support\PanelTheme.
        return \App\Support\PanelTheme::apply($panel)
            ->default()
            ->id('admin')
            // Deliberately not "admin" — some hosts run a server-wide WAF
            // (e.g. Imunify360) that blocks any path containing "admin"
            // with a 403 before PHP even runs, regardless of ModSecurity/
            // .htaccess settings within cPanel's own control.
            ->path('staff')
            ->brandName('Prompt Aid')
            // Menu order, collapsed groups and the Care / Money / Growth / People / Admin switcher.
            ->navigationGroups(\App\Support\Navigation\AdminNavigation::navigationGroups())
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn (): string => \App\Support\Navigation\AdminNavigation::switcherHtml())
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => '<script src="'.asset('assets/js/pa-modules.js').'?v='.\App\Support\PanelTheme::VERSION.'" defer></script>')
            ->brandLogo(asset('images/logo.png'))
            ->favicon(asset('images/favicon.ico'))
            ->login()
            ->darkMode(false)
            ->databaseNotifications()
            ->databaseNotificationsPolling('15s')
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => view('filament.notification-sound')->render())
            // Live counters (sidebar badges + top-bar icons) and the system-wide search.
            ->authenticatedRoutes(fn () => \Illuminate\Support\Facades\Route::get('attention', \App\Http\Controllers\Staff\AttentionController::class)->name('attention'))
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn (): string => view('filament.attention.topbar')->render())
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => '<script src="'.asset('assets/js/pa-attention.js').'?v='.\App\Support\PanelTheme::VERSION.'" defer></script><script src="'.asset('assets/js/pa-charts.js').'?v='.\App\Support\PanelTheme::VERSION.'" defer></script>')
            ->globalSearch(\App\Support\Search\SystemSearch::class)
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->globalSearchDebounce('250ms')
            ->globalSearchFieldSuffix(fn (): string => 'Ctrl K')
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => '<link rel="stylesheet" href="'.asset('assets/css/dashboards.css').'?v=3">')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                \App\Filament\Dashboard\RoleDashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                \App\Http\Middleware\EmployeePortalOnly::class,
            ]);
    }
}
