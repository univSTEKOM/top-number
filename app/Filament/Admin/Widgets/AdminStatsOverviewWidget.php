<?php

namespace App\Filament\Admin\Widgets;

use App\Services\DashboardRecapService;
use App\Services\OwnerAnalyticsService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Http\Request;

class AdminStatsOverviewWidget extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Ringkasan Operasional';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isSuperAdmin() && $user->isActive();
    }

    protected function getColumns(): int|array|null
    {
        return [
            'default' => 1,
            'sm' => 2,
            'xl' => 4,
        ];
    }

    protected function getStats(): array
    {
        $user = auth()->user();
        $recap = app(DashboardRecapService::class)->getDashboardData($user, Request::create('/dashboard', 'GET'));
        $metrics = app(OwnerAnalyticsService::class)->getDashboardMetrics();

        $topLeader = $recap['meta']['top_leader'] ?? null;
        $topSubLeader = $recap['meta']['top_sub_leader'] ?? null;

        return [
            Stat::make('Total Marketing Utama', number_format($recap['stats']['leaders'] ?? 0))
                ->description('Aktif di sistem: '.number_format($metrics['leaders_count']))
                ->color('primary'),

            Stat::make('Total Asisten Marketing', number_format($recap['stats']['sub_leaders'] ?? 0))
                ->description('Rata-rata input / akun: '.number_format($recap['stats']['avg_per_sub_leader'] ?? 0))
                ->color('info'),

            Stat::make('Total Nomor (Aktif + Arsip)', number_format($recap['stats']['contacts'] ?? 0))
                ->description('Aktif: '.number_format($metrics['active_contacts']).' | Arsip: '.number_format($metrics['archived_contacts']))
                ->color('success'),

            Stat::make('Stok Tersedia (Periode Aktif)', number_format($metrics['available_stock']))
                ->description('Belum dihubungi: '.number_format($metrics['uncontacted_contacts']).' | Invalid/Review: '.number_format($metrics['invalid_or_review_contacts']))
                ->color('warning'),

            Stat::make('Nomor Sudah Dihubungi Hari Ini', number_format($metrics['copied_today']))
                ->description('Bulan ini: '.number_format($metrics['copied_this_month']).' | Status lama: '.number_format($metrics['legacy_contacted_total']))
                ->color('info'),

            Stat::make(
                'Top Dihubungi Toploker',
                number_format((int) ($topLeader?->contacts_handled_count ?? 0)).' nomor'
            )
                ->description(
                    'MU: '.($topLeader?->name ?? 'Belum ada')
                    .' | Asisten: '.($topSubLeader?->name ?? '-')
                )
                ->color('primary'),

            Stat::make('Permintaan Stok Pending', number_format($metrics['pending_requests_count']))
                ->description('Disetujui: '.number_format($metrics['approved_requests_count']).' | Ditolak: '.number_format($metrics['rejected_requests_count']))
                ->color($metrics['pending_requests_count'] > 0 ? 'warning' : 'gray'),

            Stat::make('Reservasi Pending / Tinjauan', number_format($metrics['unresolved_batches_count']))
                ->description('Perlu tinjauan: '.number_format($metrics['review_batches_count']).' | Uncertain: '.number_format($metrics['uncertain_batches_count']))
                ->color($metrics['unresolved_batches_count'] > 0 || $metrics['review_batches_count'] > 0 ? 'danger' : 'gray'),
        ];
    }
}
