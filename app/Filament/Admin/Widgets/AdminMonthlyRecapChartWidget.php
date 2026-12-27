<?php

namespace App\Filament\Admin\Widgets;

use App\Services\DashboardRecapService;
use Filament\Widgets\ChartWidget;
use Illuminate\Http\Request;

class AdminMonthlyRecapChartWidget extends ChartWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = '60s';

    protected ?string $heading = 'Rekap Nomor per Bulan (12 Bulan Terakhir)';

    protected ?string $description = 'Dikelompokkan menurut bulan input (termasuk arsip), dibandingkan dengan jumlah sudah dihubungi.';

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '300px';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isSuperAdmin() && $user->isActive();
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $months = app(DashboardRecapService::class)->getSuperAdminMonthlyTotals(auth()->user(), Request::create('/dashboard', 'GET'));

        return [
            'labels' => $months->pluck('label')->all(),
            'datasets' => [
                [
                    'label' => 'Total Nomor Diinput',
                    'data' => $months->pluck('input_total')->all(),
                    'backgroundColor' => 'rgba(16, 185, 129, 0.7)',
                ],
                [
                    'label' => 'Sudah Dihubungi',
                    'data' => $months->pluck('contacted_total')->all(),
                    'backgroundColor' => 'rgba(59, 130, 246, 0.7)',
                ],
            ],
        ];
    }
}
