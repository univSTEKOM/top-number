<?php

namespace App\Filament\Assistant\Widgets;

use App\Filament\Assistant\Pages\AssistantDashboard;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AssistantInputTotals extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $stats = AssistantDashboard::recap()['stats'];

        return [
            Stat::make('Total semua nomor diinput', number_format($stats['contacts_total'])),
            Stat::make('Total nomor diinput bulan ini', number_format($stats['contacts_this_month'])),
        ];
    }
}
