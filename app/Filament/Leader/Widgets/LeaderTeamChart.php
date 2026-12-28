<?php

namespace App\Filament\Leader\Widgets;

use App\Filament\Leader\Pages\LeaderDashboard;
use Filament\Widgets\Widget;
use Livewire\Attributes\Locked;

class LeaderTeamChart extends Widget
{
    protected static bool $isLazy = false;

    protected string $view = 'filament.leader.widgets.team-chart';

    #[Locked]
    public bool $showInputTrend = false;

    protected function getViewData(): array
    {
        $recap = LeaderDashboard::recap();
        if ($this->showInputTrend) {
            return [
                'heading' => 'Input harian tim',
                'tone' => 'input',
                'labels' => $recap['stats']['daily_labels'],
                'counts' => $recap['assistantDailyData'],
                'reference' => $recap['assistantDailyTargetData'][0],
                'referenceLabel' => 'Acuan 1 asisten',
            ];
        }

        $leader = $recap['leader'];
        $showLeaderCopies = $leader->isSpecialChannel();

        return [
            'heading' => $showLeaderCopies ? 'Copy per Marketing Utama' : 'Input per Asisten Marketing',
            'period' => $showLeaderCopies ? 'Hari ini · '.$leader->marketingChannelLabel() : 'Hari ini',
            'tone' => $showLeaderCopies ? 'copy' : 'input',
            'rows' => collect($recap['assistantChartData'])->sortByDesc('count')->all(),
            'reference' => $recap['comparisonDailyTargets'][0] ?? 0,
            'referenceLabel' => $showLeaderCopies ? 'Target harian' : 'Target per asisten',
            'emptyMessage' => $showLeaderCopies ? 'Belum ada aktivitas copy untuk channel ini.' : 'Belum ada Asisten Marketing di tim ini.',
        ];
    }
}
