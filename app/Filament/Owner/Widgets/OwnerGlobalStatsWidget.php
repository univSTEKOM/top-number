<?php

namespace App\Filament\Owner\Widgets;

use App\Services\OwnerAnalyticsService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class OwnerGlobalStatsWidget extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Ringkasan Global Sistem';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isOwner() && $user->isActive();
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
        $metrics = app(OwnerAnalyticsService::class)->getDashboardMetrics();

        return [
            Stat::make('Total Kontak (Aktif + Arsip)', number_format($metrics['total_contacts']))
                ->icon('heroicon-o-users')
                ->extraAttributes(['class' => 'owner-stat-primary owner-stat-violet'])
                ->description(
                    'Aktif: '.number_format($metrics['active_contacts'])
                    .' | Arsip: '.number_format($metrics['archived_contacts'])
                )
                ->color('primary'),

            Stat::make('Stok Tersedia', number_format($metrics['available_stock']))
                ->icon('heroicon-o-cube')
                ->extraAttributes(['class' => 'owner-stat-primary owner-stat-teal'])
                ->description('Periode aktif '.$metrics['active_period'].' (valid & bebas reservasi)')
                ->color('success'),

            Stat::make('Nomor Sudah Dihubungi', number_format($metrics['copied_total']))
                ->icon('heroicon-o-phone-arrow-up-right')
                ->extraAttributes(['class' => 'owner-stat-primary owner-stat-blue'])
                ->description(
                    'Hari ini: '.number_format($metrics['copied_today'])
                    .' | Bulan ini: '.number_format($metrics['copied_this_month'])
                    .' | Status lama: '.number_format($metrics['legacy_contacted_total'])
                )
                ->color('info'),

            Stat::make('Belum Dihubungi', number_format($metrics['uncontacted_contacts']))
                ->icon('heroicon-o-clock')
                ->extraAttributes(['class' => 'owner-stat-primary owner-stat-amber'])
                ->description('Periode aktif (status bersama belum dihubungi)')
                ->color('warning'),

            Stat::make('Invalid / Perlu Pemeriksaan', number_format($metrics['invalid_or_review_contacts']))
                ->icon('heroicon-o-exclamation-triangle')
                ->extraAttributes(['class' => 'owner-stat-secondary owner-stat-danger'])
                ->description(
                    'Format invalid: '.number_format($metrics['invalid_phone_contacts'])
                    .' | Konflik status lama: '.number_format($metrics['legacy_review_contacts'])
                )
                ->color($metrics['invalid_or_review_contacts'] > 0 ? 'danger' : 'gray'),

            Stat::make('Permintaan Stok Pending', number_format($metrics['pending_requests_count']))
                ->icon('heroicon-o-arrow-path-rounded-square')
                ->extraAttributes(['class' => 'owner-stat-secondary owner-stat-amber'])
                ->description(
                    'Disetujui: '.number_format($metrics['approved_requests_count'])
                    .' | Ditolak: '.number_format($metrics['rejected_requests_count'])
                )
                ->color($metrics['pending_requests_count'] > 0 ? 'warning' : 'gray'),

            Stat::make('Reservasi Pending / Review', number_format($metrics['unresolved_batches_count']))
                ->icon('heroicon-o-clipboard-document-check')
                ->extraAttributes(['class' => 'owner-stat-secondary owner-stat-violet'])
                ->description(
                    'Perlu tinjauan: '.number_format($metrics['review_batches_count'])
                    .' | Clipboard tidak pasti: '.number_format($metrics['uncertain_batches_count'])
                )
                ->color($metrics['unresolved_batches_count'] > 0 || $metrics['review_batches_count'] > 0 ? 'danger' : 'gray'),

            Stat::make('Team & Akun Aktif', number_format($metrics['teams_count']).' Team')
                ->icon('heroicon-o-user-group')
                ->extraAttributes(['class' => 'owner-stat-secondary owner-stat-blue'])
                ->description(
                    'Aktif: '.number_format($metrics['active_users_count'])
                    .' (MU: '.$metrics['leaders_count'].', AM: '.$metrics['sub_leaders_count'].')'
                    .' | Nonaktif: '.$metrics['inactive_users_count']
                )
                ->color('gray'),
        ];
    }
}
