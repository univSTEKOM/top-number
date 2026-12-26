<?php

namespace App\Filament\Admin\Widgets;

use App\Services\OwnerAnalyticsService;
use Filament\Widgets\Widget;

class AdminChannelPerformanceWidget extends Widget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.owner.widgets.channel-performance';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isSuperAdmin() && $user->isActive();
    }

    protected function getViewData(): array
    {
        return [
            'channels' => app(OwnerAnalyticsService::class)->getChannelPerformance(),
        ];
    }
}
