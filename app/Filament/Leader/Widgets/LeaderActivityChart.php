<?php

namespace App\Filament\Leader\Widgets;

use App\Filament\Leader\Pages\LeaderDashboard;
use Filament\Widgets\Widget;

class LeaderActivityChart extends Widget
{
    protected static bool $isLazy = false;

    protected string $view = 'filament.leader.widgets.activity-chart';

    protected function getViewData(): array
    {
        $recap = LeaderDashboard::recap();

        return [
            'heading' => 'Copy terkonfirmasi',
            'tone' => 'copy',
            'labels' => $recap['stats']['daily_labels'],
            'counts' => $recap['mainDailyData'],
            'reference' => $recap['mainDailyTargetData'][0],
            'referenceLabel' => 'Target harian',
        ];
    }
}
