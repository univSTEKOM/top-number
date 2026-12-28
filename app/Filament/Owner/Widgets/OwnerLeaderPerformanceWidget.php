<?php

namespace App\Filament\Owner\Widgets;

use App\Services\OwnerAnalyticsService;
use Filament\Widgets\Widget;

class OwnerLeaderPerformanceWidget extends Widget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = ['default' => 'full', '2xl' => 4];

    protected string $view = 'filament.owner.widgets.leader-performance';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isOwner() && $user->isActive();
    }

    protected function getViewData(): array
    {
        return [
            'leaders' => app(OwnerAnalyticsService::class)->getLeaderPerformance(),
        ];
    }
}
