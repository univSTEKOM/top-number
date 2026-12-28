<?php

namespace App\Providers\Filament;

use App\Filament\Assistant\Pages\AssistantArchive;
use App\Filament\Assistant\Pages\AssistantContacts;
use App\Filament\Assistant\Pages\AssistantDashboard;
use App\Filament\Assistant\Pages\AssistantProfile;
use App\Http\Middleware\AuthenticateAssistant;
use App\Http\Middleware\TrackLastActivity;
use Filament\Actions\Action;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AssistantPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('asisten-marketing')
            ->path('asisten-marketing')
            ->brandName('Top Number · Asisten Marketing')
            ->authGuard('web')
            ->strictAuthorization()
            ->colors(['primary' => Color::Blue])
            ->sidebarCollapsibleOnDesktop()
            ->pages([AssistantDashboard::class, AssistantContacts::class, AssistantArchive::class, AssistantProfile::class])
            ->userMenuItems([
                'profile' => fn (Action $action): Action => $action->url(AssistantProfile::getUrl(panel: 'asisten-marketing')),
                'logout' => fn (Action $action): Action => $action->url(route('logout'))->postToUrl(),
            ])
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
            ->authMiddleware([AuthenticateAssistant::class], isPersistent: true);
    }
}
