<?php

namespace App\Providers\Filament;

use App\Filament\Leader\Pages\LeaderDashboard;
use App\Filament\Leader\Pages\LeaderProfile;
use App\Http\Middleware\AuthenticateLeader;
use App\Http\Middleware\TrackLastActivity;
use Filament\Actions\Action;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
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

class LeaderPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('leader')
            ->path('marketing-utama')
            ->brandName('Top Number · Marketing Utama')
            ->authGuard('web')
            ->strictAuthorization()
            ->colors(['primary' => Color::Blue])
            ->sidebarCollapsibleOnDesktop()
            ->discoverPages(in: app_path('Filament/Leader/Pages'), for: 'App\\Filament\\Leader\\Pages')
            ->pages([LeaderDashboard::class])
            ->userMenuItems([
                'profile' => fn (Action $action): Action => $action->url(LeaderProfile::getUrl(panel: 'leader')),
                'logout' => fn (Action $action): Action => $action->url(route('logout'))->postToUrl(),
            ])
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn () => view('filament.leader.styles'))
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
            ->authMiddleware([AuthenticateLeader::class], isPersistent: true);
    }
}
