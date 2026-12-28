<?php

namespace App\Filament\Owner\Widgets;

use App\Services\OwnerAnalyticsService;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

class OwnerDailyActivityChartWidget extends ChartWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $heading = 'Aktivitas Harian (14 Hari Terakhir)';

    protected ?string $description = 'Perbandingan jumlah nomor yang sudah dihubungi per channel dan total input harian.';

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 7];

    protected ?string $maxHeight = '220px';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isOwner() && $user->isActive();
    }

    public function getChartAssistiveContent(): string
    {
        $data = $this->getCachedData();
        $lines = [];
        foreach ($data['labels'] as $index => $label) {
            $values = array_map(fn (array $series): string => $series['label'].': '.($series['data'][$index] ?? 0), $data['datasets']);
            $lines[] = $label.': '.implode(', ', $values);
        }

        return implode('; ', $lines);
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                scales: {
                    x: { ticks: { color: () => document.documentElement.classList.contains('dark') ? '#e1e2f8' : '#555977' } },
                    y: { ticks: { color: () => document.documentElement.classList.contains('dark') ? '#e1e2f8' : '#555977' } }
                }
            }
            JS);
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
                    'label' => 'Dihubungi Toploker',
                    'data' => $trend['toploker'],
                    'backgroundColor' => '#397BFF',
                    'borderRadius' => 4,
                ],
                [
                    'label' => 'Dihubungi Topmatch',
                    'data' => $trend['topmatch'],
                    'backgroundColor' => '#A78BFA',
                    'borderRadius' => 4,
                ],
                [
                    'label' => 'Dihubungi Kerja Malam',
                    'data' => $trend['kerja_malam'],
                    'backgroundColor' => '#FFB52E',
                    'borderRadius' => 4,
                ],
                [
                    'label' => 'Input Kontak Harian',
                    'data' => $trend['inputs'],
                    'backgroundColor' => '#34D399',
                    'borderRadius' => 4,
                ],
            ],
        ];
    }
}
