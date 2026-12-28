<?php

namespace App\Filament\Leader\Widgets;

use App\Filament\Leader\Pages\LeaderDashboard;
use Filament\Widgets\Widget;

class LeaderOverview extends Widget
{
    protected static bool $isLazy = false;

    protected string $view = 'filament.leader.widgets.overview';

    protected function getViewData(): array
    {
        ['mainTargetData' => $target, 'stats' => $stock, 'recentCopies' => $recentCopies, 'leader' => $leader] = LeaderDashboard::recap();

        return [
            'target' => $target,
            'stock' => $stock,
            'recentCopies' => $recentCopies->take(3),
            'leader' => $leader,
        ];
    }
}
