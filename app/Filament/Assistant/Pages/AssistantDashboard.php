<?php

namespace App\Filament\Assistant\Pages;

use App\Filament\Assistant\Widgets\AssistantDailyInputs;
use App\Filament\Assistant\Widgets\AssistantInputTotals;
use App\Models\Team;
use App\Services\DashboardRecapService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Panel;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;

class AssistantDashboard extends AssistantPage
{
    protected static ?string $slug = 'dashboard';

    protected static ?string $title = 'Dashboard';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?int $navigationSort = 0;

    protected string $view = 'filament.assistant.pages.dashboard';

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public function getSubheading(): string
    {
        $assistant = static::assistant();
        $teams = Team::whereKey($assistant->inputTeamIds())->orderBy('name')->pluck('name')->join(', ');

        return $assistant->marketingChannelLabel().' · '.$teams;
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('openInputs')->label('Mulai Input Nomor')->icon(Heroicon::OutlinedPhone)
            ->url(AssistantContacts::getUrl(panel: 'asisten-marketing'))];
    }

    protected function getHeaderWidgets(): array
    {
        return [AssistantInputTotals::class, AssistantDailyInputs::class];
    }

    #[Unexposed]
    public static function recap(): array
    {
        $assistant = static::assistant();
        $request = request();

        if (! $request->attributes->has(self::class)) {
            $request->attributes->set(self::class, app(DashboardRecapService::class)->getDashboardData($assistant, $request));
        }

        return $request->attributes->get(self::class);
    }
}
