<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Widgets\AdminAttentionWidget;
use App\Filament\Admin\Widgets\AdminChannelPerformanceWidget;
use App\Filament\Admin\Widgets\AdminComparisonWidget;
use App\Filament\Admin\Widgets\AdminMonthlyRecapChartWidget;
use App\Filament\Admin\Widgets\AdminStatsOverviewWidget;
use Filament\Pages\Dashboard;

class AdminDashboard extends Dashboard
{
    protected static ?string $title = 'Dashboard Operasional Superadmin';

    protected static ?string $navigationLabel = 'Dashboard';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isSuperAdmin() && $user->isActive();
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
            AdminStatsOverviewWidget::class,
            AdminChannelPerformanceWidget::class,
            AdminMonthlyRecapChartWidget::class,
            AdminComparisonWidget::class,
            AdminAttentionWidget::class,
        ];
    }
}
