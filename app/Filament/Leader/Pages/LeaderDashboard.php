<?php

namespace App\Filament\Leader\Pages;

use App\Services\DashboardRecapService;
use Filament\Actions\Action;
use Filament\Panel;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class LeaderDashboard extends LeaderPage
{
    protected static ?string $slug = 'dashboard';

    protected static ?string $title = 'Dashboard';

    protected static ?int $navigationSort = 0;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected string $view = 'filament.leader.pages.dashboard';

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public function getSubheading(): string|Htmlable|null
    {
        $leader = $this->leader();

        return $leader->team->name.' · '.$leader->marketingChannelLabel();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('openStock')->label('Buka stok nomor')->icon(Heroicon::OutlinedPhone)
                ->url(LeaderStock::getUrl(panel: 'leader')),
        ];
    }

    protected function getViewData(): array
    {
        return static::recap();
    }

    #[Unexposed]
    public static function recap(): array
    {
        abort_unless(static::canAccess(), 403);
        $request = request();
        $data = $request->attributes->get(self::class);
        if ($data === null) {
            $leader = $request->user();
            $data = ['leader' => $leader] + app(DashboardRecapService::class)->getDashboardData($leader, $request);
            $request->attributes->set(self::class, $data);
        }

        return $data;
    }
}
