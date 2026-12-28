<?php

namespace App\Filament\Assistant\Widgets;

use App\Filament\Assistant\Pages\AssistantDashboard;
use Filament\Widgets\ChartWidget;

class AssistantDailyInputs extends ChartWidget
{
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Input harian';

    protected ?string $description = 'Jumlah input selama tujuh hari terakhir dan target harian.';

    protected ?string $maxHeight = '320px';

    protected function getData(): array
    {
        $recap = AssistantDashboard::recap();

        return [
            'labels' => $recap['stats']['daily_labels'],
            'datasets' => [
                ['label' => 'Target harian', 'type' => 'line', 'data' => $recap['subLeaderDailyTargetData'], 'borderColor' => '#d97706', 'backgroundColor' => '#d97706'],
                ['label' => 'Jumlah input', 'data' => $recap['subLeaderDailyData'], 'backgroundColor' => '#2563eb'],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
