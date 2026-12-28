<?php

namespace App\Filament\Owner\Pages;

use App\Filament\Owner\Widgets\OwnerAttentionWidget;
use App\Filament\Owner\Widgets\OwnerChannelPerformanceWidget;
use App\Filament\Owner\Widgets\OwnerDailyActivityChartWidget;
use App\Filament\Owner\Widgets\OwnerGlobalStatsWidget;
use App\Filament\Owner\Widgets\OwnerLeaderPerformanceWidget;
use App\Filament\Owner\Widgets\OwnerTeamPerformanceWidget;
use App\Filament\Owner\Widgets\OwnerWelcomeWidget;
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

    public function getExtraBodyAttributes(): array
    {
        return ['class' => 'owner-dashboard'];
    }

    public function getColumns(): int|array
    {
        return [
            'default' => 1,
            'xl' => 12,
        ];
    }

    public function getWidgets(): array
    {
        return [
            OwnerWelcomeWidget::class,
            OwnerGlobalStatsWidget::class,
            OwnerDailyActivityChartWidget::class,
            OwnerChannelPerformanceWidget::class,
            OwnerTeamPerformanceWidget::class,
            OwnerLeaderPerformanceWidget::class,
            OwnerAttentionWidget::class,
        ];
    }
}
