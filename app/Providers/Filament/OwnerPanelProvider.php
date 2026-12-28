<?php

namespace App\Providers\Filament;

use App\Filament\Owner\Pages\OwnerDashboard;
use App\Http\Middleware\AuthenticateOwner;
use App\Http\Middleware\TrackLastActivity;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class OwnerPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('owner')
            ->path('owner')
            ->spa()
            ->profile(isSimple: false)
            ->brandName('Top Number - Owner')
            ->brandLogo(fn () => asset('images/topnumber-refined-light.svg'))
            ->darkModeBrandLogo(fn () => asset('images/topnumber-refined-dark.svg'))
            ->brandLogoHeight('2rem')
            ->topbar(false)
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('14.6875rem')
            ->authGuard('web')
            ->strictAuthorization()
            ->colors([
                'primary' => Color::Blue,
            ])
            ->navigationGroups([
                NavigationGroup::make('Manajemen'),
                NavigationGroup::make('Operasional & Monitoring'),
                NavigationGroup::make('Riwayat & Archive'),
                NavigationGroup::make('Laporan & Audit'),
            ])
            ->discoverResources(in: app_path('Filament/Owner/Resources'), for: 'App\\Filament\\Owner\\Resources')
            ->discoverPages(in: app_path('Filament/Owner/Pages'), for: 'App\\Filament\\Owner\\Pages')
            ->pages([
                OwnerDashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Owner/Widgets'), for: 'App\\Filament\\Owner\\Widgets')
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
                TrackLastActivity::class,
            ])
            ->authMiddleware([
                AuthenticateOwner::class,
            ])
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn () => view('filament.owner.styles'),
            );
    }
}
