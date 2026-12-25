<?php

namespace App\Filament\Owner\Pages;

use App\Filament\Owner\Widgets\OwnerAttentionWidget;
use App\Filament\Owner\Widgets\OwnerChannelPerformanceWidget;
use App\Filament\Owner\Widgets\OwnerDailyActivityChartWidget;
use App\Filament\Owner\Widgets\OwnerGlobalStatsWidget;
use App\Filament\Owner\Widgets\OwnerLeaderPerformanceWidget;
use App\Filament\Owner\Widgets\OwnerTeamPerformanceWidget;
use Filament\Pages\Dashboard;

class OwnerDashboard extends Dashboard
{
    protected static ?string $title = 'Dashboard Global Owner';

    protected static ?string $navigationLabel = 'Dashboard Global';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isOwner() && $user->isActive();
    }

    public function getColumns(): int|array
    {
        return [
            'default' => 1,
            'xl' => 2,
        ];
    }

    public function getWidgets(): array
    {
        return [
            OwnerGlobalStatsWidget::class,
            OwnerChannelPerformanceWidget::class,
            OwnerDailyActivityChartWidget::class,
            OwnerTeamPerformanceWidget::class,
            OwnerLeaderPerformanceWidget::class,
            OwnerAttentionWidget::class,
        ];
    }
}
