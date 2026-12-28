<?php

namespace App\Filament\Owner\Widgets;

use App\Services\OwnerAnalyticsService;
use Filament\Widgets\Widget;

class OwnerChannelPerformanceWidget extends Widget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 5];

    protected string $view = 'filament.owner.widgets.channel-performance';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isOwner() && $user->isActive();
    }

    protected function getViewData(): array
    {
        return [
            'channels' => app(OwnerAnalyticsService::class)->getChannelPerformance(),
        ];
    }
}
