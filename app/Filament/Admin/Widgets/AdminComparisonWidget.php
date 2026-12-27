<?php

namespace App\Filament\Admin\Widgets;

use App\Models\User;
use App\Services\DashboardRecapService;
use Filament\Widgets\Widget;
use Illuminate\Http\Request;

class AdminComparisonWidget extends Widget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.admin.widgets.comparison-summary';

    public string $leaderChartDate = '';

    public string $subLeaderChartDate = '';

    public string $selectedMonth = '';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isSuperAdmin() && $user->isActive();
    }

    public function mount(): void
    {
        $today = now()->toDateString();
        $this->leaderChartDate = $today;
        $this->subLeaderChartDate = $today;
        $this->selectedMonth = now()->format('Y-m');
    }

    protected function getViewData(): array
    {
        $request = Request::create('/dashboard', 'GET', [
            'leader_chart_date' => $this->leaderChartDate ?: now()->toDateString(),
            'sub_leader_chart_date' => $this->subLeaderChartDate ?: now()->toDateString(),
            'leader_chart_month' => preg_match('/^\d{4}-\d{2}$/', $this->selectedMonth) ? $this->selectedMonth : now()->format('Y-m'),
        ]);

        $recap = app(DashboardRecapService::class)->getSuperAdminComparison(auth()->user(), $request);

        return [
            'meta' => $recap['meta'],
            'leaderComparisonData' => $recap['leaderComparisonData'],
            'topmatchComparisonData' => $recap['topmatchComparisonData'],
            'kerjaMalamComparisonData' => $recap['kerjaMalamComparisonData'],
            'subLeaderComparisonData' => $recap['subLeaderComparisonData'],
            'teamComparisonData' => $recap['teamComparisonData'],
            'leaderChartDate' => $recap['leaderChartDate'],
            'subLeaderChartDate' => $recap['subLeaderChartDate'],
            'selectedMonth' => $recap['selectedMonth'],
            'invalidChannelLeadersCount' => User::query()
                ->where('role', User::ROLE_LEADER)
                ->whereNotNull('marketing_channel')
                ->whereNotIn('marketing_channel', User::allMarketingChannels())
                ->count(),
        ];
    }
}
