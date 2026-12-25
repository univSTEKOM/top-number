<?php

namespace App\Filament\Owner\Widgets;

use App\Services\OwnerAnalyticsService;
use Filament\Widgets\ChartWidget;

class OwnerDailyActivityChartWidget extends ChartWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $heading = 'Aktivitas Harian (14 Hari Terakhir)';

    protected ?string $description = 'Perbandingan jumlah nomor berhasil dicopy per channel (berdasarkan waktu copy terkonfirmasi) dan total input harian.';

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '320px';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isOwner() && $user->isActive();
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $trend = app(OwnerAnalyticsService::class)->getDailyActivityTrend(14);

        return [
            'labels' => $trend['labels'],
            'datasets' => [
                [
                    'label' => 'Copy Toploker',
                    'data' => $trend['toploker'],
                    'backgroundColor' => 'rgba(59, 130, 246, 0.75)',
                ],
                [
                    'label' => 'Copy Topmatch',
                    'data' => $trend['topmatch'],
                    'backgroundColor' => 'rgba(139, 92, 246, 0.75)',
                ],
                [
                    'label' => 'Copy Kerja Malam',
                    'data' => $trend['kerja_malam'],
                    'backgroundColor' => 'rgba(245, 158, 11, 0.75)',
                ],
                [
                    'label' => 'Input Kontak Harian',
                    'data' => $trend['inputs'],
                    'backgroundColor' => 'rgba(16, 185, 129, 0.65)',
                ],
            ],
        ];
    }
}
