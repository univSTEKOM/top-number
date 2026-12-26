<?php

namespace App\Filament\Admin\Pages;

use App\Models\MarketingActivity;
use App\Models\Team;
use App\Models\User;
use App\Services\OwnerAnalyticsService;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class AdminReports extends Page
{
    protected static ?string $slug = 'reports';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static string|UnitEnum|null $navigationGroup = 'Laporan & Riwayat';

    protected static ?string $navigationLabel = 'Laporan & Export';

    protected static ?string $title = 'Laporan & Export Performa';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.admin.pages.admin-reports';

    public ?string $startDate = null;

    public ?string $endDate = null;

    public ?string $teamId = null;

    public ?string $channel = null;

    public ?string $leaderId = null;

    public ?string $assistantId = null;

    public string $activePreset = 'today';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isSuperAdmin() && $user->isActive();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $today = now()->toDateString();
        $this->startDate = $today;
        $this->endDate = $today;
        $this->activePreset = 'today';
    }

    public function updatedStartDate(): void
    {
        $this->activePreset = 'custom';
    }

    public function updatedEndDate(): void
    {
        $this->activePreset = 'custom';
    }

    public function applyDatePreset(string $preset): void
    {
        $today = now()->toDateString();

        match ($preset) {
            'today' => [$this->startDate = $today, $this->endDate = $today],
            '7d' => [$this->startDate = now()->subDays(6)->toDateString(), $this->endDate = $today],
            '30d' => [$this->startDate = now()->subDays(29)->toDateString(), $this->endDate = $today],
            'month' => [$this->startDate = now()->startOfMonth()->toDateString(), $this->endDate = now()->endOfMonth()->toDateString()],
            default => null,
        };

        $this->activePreset = $preset;
    }

    public function resetFilters(): void
    {
        $today = now()->toDateString();
        $this->startDate = $today;
        $this->endDate = $today;
        $this->activePreset = 'today';
        $this->teamId = null;
        $this->channel = null;
        $this->leaderId = null;
        $this->assistantId = null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportPerformanceCsv')
                ->label('Export Performa CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->authorize(fn (): bool => static::canAccess())
                ->action(fn (): StreamedResponse => $this->exportCsv()),
            Action::make('exportActivitiesCsv')
                ->label('Export Aktivitas Snapshot CSV')
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->color('gray')
                ->authorize(fn (): bool => static::canAccess())
                ->action(fn (): StreamedResponse => $this->exportActivitiesCsv()),
        ];
    }

    public function exportCsv(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);

        [$start, $end] = $this->resolvedRange();
        $teamId = $this->teamId ? (int) $this->teamId : null;
        $channel = $this->channel ?: null;
        $leaderId = $this->leaderId ? (int) $this->leaderId : null;

        $ranking = app(OwnerAnalyticsService::class)->getLeaderPerformance($start, $end, $teamId, $channel, $leaderId);

        return response()->streamDownload(function () use ($ranking, $start, $end): void {
            $handle = fopen('php://output', 'w');
            $safe = fn ($text) => preg_match('/^[=+@\-\t\r]/', (string) $text) ? "'".$text : (string) $text;

            fputcsv($handle, [
                'Periode',
                'Rank',
                'Identitas Historis',
                'Marketing Utama (Snapshot)',
                'Team',
                'Channel',
                'Sudah Dihubungi',
                'Status Lama (Dihubungi)',
                'Target Periode',
                'Pencapaian (%)',
            ], escape: '');

            foreach ($ranking as $row) {
                fputcsv($handle, array_map($safe, [
                    $start->toDateString().' s/d '.$end->toDateString(),
                    $row['rank'],
                    $row['identity'],
                    $row['actor_name'],
                    $row['team_name'],
                    $row['channel_label'],
                    $row['copied'],
                    $row['legacy_contacted'] ?? 0,
                    $row['period_target'],
                    $row['achievement_pct'].'%',
                ]), escape: '');
            }

            fclose($handle);
        }, 'laporan-performa-superadmin-'.now()->format('Ymd_His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportActivitiesCsv(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);

        [$start, $end] = $this->resolvedRange();
        $teamId = $this->teamId ? (int) $this->teamId : null;
        $channel = $this->channel ?: null;
        $leaderId = $this->leaderId ? (int) $this->leaderId : null;

        $query = MarketingActivity::query()
            ->whereBetween('occurred_at', [$start, $end])
            ->when($teamId, fn (Builder $q) => $q->where('team_id', $teamId))
            ->when($channel, fn (Builder $q) => $q->where('marketing_channel', $channel))
            ->when($leaderId, fn (Builder $q) => $q->forActor($leaderId));

        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');
            $safe = fn ($text) => preg_match('/^[=+@\-\t\r]/', (string) $text) ? "'".$text : (string) $text;

            fputcsv($handle, [
                'Tim ID',
                'Marketing Utama (snapshot)',
                'Channel',
                'Nomor',
                'Sumber',
                'Status Tercatat',
                'Waktu',
                'Pelaku ID snapshot',
                'Identitas historis',
            ], escape: '');

            $query->orderBy('id')->chunkById(200, function ($activities) use ($handle, $safe): void {
                foreach ($activities as $a) {
                    fputcsv($handle, array_map($safe, [
                        $a->team_id,
                        $a->actor_name,
                        $a->marketing_channel,
                        $a->phone,
                        $a->source,
                        $a->is_contacted ? 'Sudah Dihubungi' : 'Belum Dihubungi',
                        $a->occurred_at?->format('Y-m-d H:i:s'),
                        $a->actor_id,
                        $a->actor_id !== null
                            ? 'actor:'.$a->actor_id
                            : ($a->user_id !== null ? 'actor:'.$a->user_id : 'activity:'.$a->id),
                    ]), escape: '');
                }
            });

            fclose($handle);
        }, 'aktivitas-marketing-'.now()->format('Ymd_His').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public function resolvedRange(): array
    {
        $start = $this->startDate ? Carbon::parse($this->startDate)->startOfDay() : now()->startOfDay();
        $end = $this->endDate ? Carbon::parse($this->endDate)->endOfDay() : $start->copy()->endOfDay();

        if ($end->lt($start)) {
            $end = $start->copy()->endOfDay();
        }

        return [$start, $end];
    }

    public function getReportDataProperty(): array
    {
        [$start, $end] = $this->resolvedRange();
        $teamId = $this->teamId ? (int) $this->teamId : null;
        $channel = $this->channel ?: null;
        $leaderId = $this->leaderId ? (int) $this->leaderId : null;
        $assistantId = $this->assistantId ? (int) $this->assistantId : null;

        $analytics = app(OwnerAnalyticsService::class);

        $channelPerformance = $analytics->getChannelPerformance($start, $end, includeSummaryTotals: false);
        $leaderRanking = $analytics->getLeaderPerformance($start, $end, $teamId, $channel, $leaderId);
        $assistantRanking = $analytics->getAssistantPerformance($start, $end, $teamId, $channel, $assistantId);
        $teamComparison = $analytics->getTeamPerformance($start, $end);

        if ($teamId) {
            $teamComparison = $teamComparison->where('team_id', $teamId)->values();
        }

        $recentActivities = MarketingActivity::query()
            ->with('team:id,name')
            ->whereBetween('occurred_at', [$start, $end])
            ->when($teamId, fn (Builder $q) => $q->where('team_id', $teamId))
            ->when($channel, fn (Builder $q) => $q->where('marketing_channel', $channel))
            ->when($leaderId, fn (Builder $q) => $q->forActor($leaderId))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return [
            'start' => $start,
            'end' => $end,
            'channelPerformance' => $channelPerformance,
            'leaderRanking' => $leaderRanking,
            'assistantRanking' => $assistantRanking,
            'teamComparison' => $teamComparison,
            'recentActivities' => $recentActivities,
            'totalConfirmedCopies' => $leaderRanking->sum('copied'),
            'totalLegacyContacted' => $leaderRanking->sum('legacy_contacted'),
            'totalAssistantInputs' => $assistantRanking->sum('total_inputs'),
        ];
    }

    public function getTeamsProperty(): Collection
    {
        return Team::query()->orderBy('name')->pluck('name', 'id');
    }

    public function getLeadersProperty(): Collection
    {
        return User::query()->where('role', User::ROLE_LEADER)->orderBy('name')->pluck('name', 'id');
    }

    public function getAssistantsProperty(): Collection
    {
        return User::query()->where('role', User::ROLE_SUB_LEADER)->orderBy('name')->pluck('name', 'id');
    }
}
