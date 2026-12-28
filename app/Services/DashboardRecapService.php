<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\MarketingActivity;
use App\Models\Team;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardRecapService
{
    public function getDashboardData(User $user, Request $request): array
    {
        abort_unless($user->isSuperAdmin() || $user->hasValidMarketingAssignment(), 403);
        if ($user->role === User::ROLE_SUPERADMIN) {
            return $this->getSuperAdminDashboardData($request);
        }

        if ($user->role === User::ROLE_LEADER) {
            return $this->getLeaderDashboardData($user);
        }

        return $this->getSubLeaderDashboardData($user);
    }

    public function getSuperAdminOverview(User $user): array
    {
        abort_unless($user->isSuperAdmin(), 403);

        return [
            'stats' => $this->buildSuperAdminStats(),
            'meta' => [
                'top_leader' => app(ActivitySummaryService::class)->ranking($this->copyActivities()->where('marketing_channel', User::MARKETING_CHANNEL_TOPLOKER))->first(),
                'top_sub_leader' => $this->getTopSubLeader(),
            ],
        ];
    }

    public function getSuperAdminMonthlyTotals(User $user, Request $request): Collection
    {
        abort_unless($user->isSuperAdmin(), 403);
        [$year, $month] = $this->parseYearAndMonth($this->getSelectedMonth($request));

        return $this->buildMonthlyTotalsData($year, $month);
    }

    public function getSuperAdminComparison(User $user, Request $request): array
    {
        abort_unless($user->isSuperAdmin(), 403);

        return $this->buildSuperAdminComparison($request);
    }

    private function buildSuperAdminComparison(Request $request): array
    {
        $selectedMonth = $this->getSelectedMonth($request);
        [$year, $month] = $this->parseYearAndMonth($selectedMonth);
        $leaderChartDate = $this->getLeaderChartDate($request);
        $subLeaderChartDate = $this->getSubLeaderChartDate($request);

        return [
            'meta' => $this->buildSuperAdminMeta(),
            'leaderComparisonData' => $this->getLeaderComparisonDataForDay($leaderChartDate),
            'topmatchComparisonData' => $this->getTopmatchLeaderComparisonDataForDay($leaderChartDate),
            'kerjaMalamComparisonData' => $this->getKerjaMalamLeaderComparisonDataForDay($leaderChartDate),
            'subLeaderComparisonData' => $this->getSubLeaderComparisonDataForDay($subLeaderChartDate),
            'teamComparisonData' => $this->getTeamComparisonData($year, $month),
            'selectedMonth' => $selectedMonth,
            'leaderChartDate' => $leaderChartDate,
            'subLeaderChartDate' => $subLeaderChartDate,
        ];
    }

    private function getSuperAdminDashboardData(Request $request): array
    {
        $comparison = $this->buildSuperAdminComparison($request);
        [$year, $month] = $this->parseYearAndMonth($comparison['selectedMonth']);

        return array_merge($this->emptyPayload(), $comparison, [
            'stats' => $this->buildSuperAdminStats(),
            'monthlyTotalsData' => $this->buildMonthlyTotalsData($year, $month),
        ]);
    }

    private function getLeaderDashboardData(User $user): array
    {
        $channel = $user->effectiveMarketingChannel();
        $target = $user->getDailyTarget();
        $teamId = $user->stockTeamId() ?? 0;
        $stockStats = $this->getLeaderStockStats($user);
        $copies = $this->leaderCopies($user);
        $handledToday = (clone $copies)->whereDate('occurred_at', today())->count();
        $mainTargetData = $this->buildMainTargetData($handledToday, $target);
        $dates = $this->buildDateLabels(7);
        $assistants = ContactFilter::assignedAssistants($teamId)->orderBy('name')->get();
        $inputs = $this->getAllContactsQuery()->where('team_id', $teamId)->whereDate('created_at', today())
            ->selectRaw('COALESCE(input_by, sub_leader_id) as author_id, COUNT(*) as total')->groupBy('author_id')->pluck('total', 'author_id');
        $assistantChart = $assistants->map(fn ($a) => ['label' => $a->name, 'count' => (int) ($inputs[$a->id] ?? 0)])->all();
        if ($user->isSpecialChannel()) {
            $peers = User::where('role', User::ROLE_LEADER)->where('team_id', $teamId)->where('marketing_channel', $channel)->get();
            $ranking = app(ActivitySummaryService::class)->ranking($this->copyActivities()->where('team_id', $teamId)
                ->where('marketing_channel', $channel)->whereDate('occurred_at', today()));
            $assistantChart = $ranking->map(fn ($a) => ['label' => $a->name, 'count' => $a->contacts_handled_count])
                ->concat($peers->reject(fn ($a) => $ranking->contains('actor_id', $a->id))->map(fn ($a) => ['label' => $a->name.' (#'.$a->id.')', 'count' => 0]))->all();
        }

        return array_merge($this->emptyPayload(), [
            'stats' => [
                ...$stockStats,
                'contacts_this_month' => $stockStats['contacts'],
                'sub_leaders' => $assistants->count(),
                'target' => $target,
                'progress' => $mainTargetData['progress'],
                'daily_labels' => $this->formatDailyLabels($dates),
                'legacy_contacted' => MarketingActivity::where('team_id', $teamId)->where('source', 'legacy_status')->where('is_contacted', true)->count(),
            ],
            'assistantChartData' => $assistantChart,
            'mainTargetData' => $mainTargetData,
            'mainDailyData' => $this->pluckDailyCounts(clone $copies, 'occurred_at', $dates),
            'mainDailyTargetData' => $this->buildDailyTargetData($target, 7),
            'assistantDailyData' => $this->pluckDailyCounts($this->getAllContactsQuery()->where('team_id', $teamId), 'created_at', $dates),
            'assistantDailyTargetData' => $this->buildDailyTargetData(User::TARGET_SUB_LEADER, 7),
            'comparisonDailyTargets' => $this->buildDailyTargetData($user->isSpecialChannel() ? $target : User::TARGET_SUB_LEADER, count($assistantChart)),
            'recentCopies' => (clone $copies)->latest('occurred_at')->orderByDesc('id')->limit(5)->get(),
        ]);
    }

    public function getLeaderStockStats(User $user): array
    {
        abort_unless($user->isLeader() && $user->hasValidMarketingAssignment(), 403);
        $stock = Contact::activeTeamStock($user);

        return [
            'contacts' => (clone $stock)->count(),
            'contacted' => (clone $stock)->sharedContacted()->count(),
            'available' => (clone $stock)->availableForCopy()->count(),
            'reserved' => (clone $stock)->reservedForCopy()->count(),
        ];
    }

    public function getLeaderDailyPerformance(User $user, ?string $start, ?string $end, ?string $historicalChannel = null): Collection
    {
        abort_unless($user->isLeader() && $user->hasValidMarketingAssignment(), 403);
        $channel = $historicalChannel ?? $user->effectiveMarketingChannel();
        $target = User::dailyTargetForChannel($channel);
        $start ??= $end === null ? today()->subDays(6)->toDateString() : null;

        return $this->leaderCopies($user, $channel)->whereNotNull('occurred_at')
            ->when($start, fn (Builder $query) => $query->where('occurred_at', '>=', Carbon::parse($start)->startOfDay()))
            ->when($end, fn (Builder $query) => $query->where('occurred_at', '<=', Carbon::parse($end)->endOfDay()))
            ->selectRaw('DATE(occurred_at) as activity_date, COUNT(*) as total')
            ->groupBy('activity_date')->orderByDesc('activity_date')->pluck('total', 'activity_date')
            ->map(fn ($total) => $this->buildMainTargetData((int) $total, $target));
    }

    private function leaderCopies(User $user, ?string $channel = null): Builder
    {
        return $this->copyActivities()->forActor($user->id)->where('team_id', $user->stockTeamId() ?? 0)
            ->where('marketing_channel', $channel ?? $user->effectiveMarketingChannel());
    }

    private function getSubLeaderDashboardData(User $user): array
    {
        $contactsTotal = $this->getAllContactsQuery()->whereRaw('COALESCE(input_by, sub_leader_id) = ?', [$user->id])->count();
        $contactsThisMonth = $this->getAllContactsQuery()->whereRaw('COALESCE(input_by, sub_leader_id) = ?', [$user->id])
            ->where('period_key', Contact::activePeriodKey())
            ->count();

        $stats = [
            'contacts' => $contactsThisMonth,
            'contacts_total' => $contactsTotal,
            'contacts_this_month' => $contactsThisMonth,
            'target' => User::TARGET_SUB_LEADER,
            'progress' => User::TARGET_SUB_LEADER > 0
                ? min(100, (int) round(($this->getAllContactsQuery()->whereRaw('COALESCE(input_by, sub_leader_id) = ?', [$user->id])->whereDate('created_at', today())->count() / User::TARGET_SUB_LEADER) * 100))
                : 0,
        ];

        $dateLabels = $this->buildDateLabels(7);
        $subLeaderDailyData = $this->pluckDailyCounts(
            $this->getAllContactsQuery()->whereRaw('COALESCE(input_by, sub_leader_id) = ?', [$user->id]),
            'created_at',
            $dateLabels
        );

        $subLeaderDailyTargetData = $this->buildDailyTargetData(User::TARGET_SUB_LEADER, 7);

        return array_merge($this->emptyPayload(), [
            'stats' => array_merge($stats, [
                'daily_labels' => $this->formatDailyLabels($dateLabels),
            ]),
            'subLeaderDailyData' => $subLeaderDailyData,
            'subLeaderDailyTargetData' => $subLeaderDailyTargetData,
        ]);
    }

    private function buildSuperAdminStats(): array
    {
        $leadersCount = User::where('role', User::ROLE_LEADER)->count();
        $subLeadersCount = User::where('role', User::ROLE_SUB_LEADER)->count();
        $contactsCount = DB::table('contacts')->count() + DB::table('contact_histories')->count();
        $assistantInputs = $this->contactAuthors()->whereIn(DB::raw('COALESCE(input_by, sub_leader_id)'), User::where('role', User::ROLE_SUB_LEADER)->select('id'))->count();

        return [
            'leaders' => $leadersCount,
            'sub_leaders' => $subLeadersCount,
            'contacts' => $contactsCount,
            'avg_per_sub_leader' => $subLeadersCount > 0
                ? (int) round($assistantInputs / $subLeadersCount)
                : 0,
        ];
    }

    private function buildSuperAdminMeta(): array
    {
        $top = function (string $channel) {
            return app(ActivitySummaryService::class)->ranking($this->copyActivities()->where('marketing_channel', $channel))->first();
        };

        return [
            'sub_leaders_without_leader' => User::where('role', User::ROLE_SUB_LEADER)->whereNull('leader_id')->count(),
            'top_leader' => $top(User::MARKETING_CHANNEL_TOPLOKER),
            'top_topmatch' => $top(User::MARKETING_CHANNEL_TOPMATCH),
            'top_kerja_malam' => $top(User::MARKETING_CHANNEL_KERJA_MALAM),
            'top_sub_leader' => $this->getTopSubLeader(),
        ];
    }

    private function getTopSubLeader(): ?User
    {
        return User::where('role', User::ROLE_SUB_LEADER)
            ->leftJoinSub($this->contactAuthors()->selectRaw('COALESCE(input_by, sub_leader_id) as author_id, COUNT(*) as total')->groupBy('author_id'), 'input_counts', 'users.id', '=', 'input_counts.author_id')
            ->select('users.*')->selectRaw('COALESCE(input_counts.total, 0) as contacts_entered_count')->orderByDesc('contacts_entered_count')->first();
    }

    private function getLeaderComparisonDataForDay(string $date): Collection
    {
        return $this->channelComparison(User::MARKETING_CHANNEL_TOPLOKER, $date);
    }

    private function getTopmatchLeaderComparisonDataForDay(string $date): Collection
    {
        return $this->channelComparison(User::MARKETING_CHANNEL_TOPMATCH, $date);
    }

    private function getKerjaMalamLeaderComparisonDataForDay(string $date): Collection
    {
        return $this->channelComparison(User::MARKETING_CHANNEL_KERJA_MALAM, $date);
    }

    private function copyActivities()
    {
        return MarketingActivity::confirmedCopies();
    }

    private function channelComparison(string $channel, string $date): Collection
    {
        // Snapshot attribution survives changes to users, teams, and the live contacts table.
        return app(ActivitySummaryService::class)->ranking($this->copyActivities()->where('marketing_channel', $channel)->whereDate('occurred_at', $date))
            ->map(fn ($row) => ['identity' => $row->identity, 'label' => $row->name, 'total' => $row->contacts_handled_count, 'contacted' => $row->contacts_handled_count]);
    }

    private function getSubLeaderComparisonDataForDay(string $date): Collection
    {
        $start = Carbon::parse($date)->startOfDay();
        $counts = $this->getAllContactsQuery($start, $start->copy()->addDay())
            ->selectRaw('COALESCE(input_by, sub_leader_id) as author_id, COUNT(*) as total_count, SUM(is_contacted) as contacted_count')
            ->groupBy('author_id');

        return User::where('users.role', User::ROLE_SUB_LEADER)
            ->leftJoin('users as leaders', 'users.leader_id', '=', 'leaders.id')
            ->leftJoinSub($counts, 'daily', 'users.id', '=', 'daily.author_id')
            ->select('users.id', 'users.name', 'leaders.name as leader_name')
            ->selectRaw('COALESCE(daily.total_count, 0) as total_count, COALESCE(daily.contacted_count, 0) as contacted_count')
            ->orderByDesc('total_count')
            ->get()
            ->map(function ($item) {
                $totalCount = (int) $item->total_count;
                $contactedCount = (int) $item->contacted_count;

                return [
                    'label' => $item->name,
                    'group' => $item->leader_name ?? 'Tanpa Leader',
                    'total' => $totalCount,
                    'contacted' => $contactedCount,
                    'uncontacted' => max($totalCount - $contactedCount, 0),
                ];
            });
    }

    private function getTeamComparisonData(int $year, int $month): Collection
    {
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->addMonth();
        $stock = $this->getAllContactsQuery($start, $end)
            ->selectRaw('team_id, COUNT(*) as total, SUM(CASE WHEN is_contacted = 1 THEN 1 ELSE 0 END) as contacted')->groupBy('team_id')->get()->keyBy('team_id');
        $copies = $this->copyActivities()->where('occurred_at', '>=', $start)->where('occurred_at', '<', $end)
            ->selectRaw('team_id, COUNT(*) as total')->groupBy('team_id')->pluck('total', 'team_id');

        $teams = Team::orderBy('name')->get()->keyBy('id');

        return $teams->keys()->merge($stock->keys())->merge($copies->keys())->unique()->values()->map(function ($id) use ($teams, $stock, $copies) {
            $row = $stock->get($id);
            $total = (int) ($row->total ?? 0);
            $contacted = (int) ($row->contacted ?? 0);

            return ['team_id' => $id, 'label' => ($teams->get($id)?->name ?? ($id ? 'Tim historis' : 'Tanpa tim')).' (#'.($id ?: '?').')',
                'total' => $total, 'contacted' => $contacted, 'uncontacted' => $total - $contacted, 'copies' => (int) ($copies[$id] ?? 0)];
        });
    }

    private function buildMonthlyTotalsData(int $year, int $month): Collection
    {
        $end = Carbon::create($year, $month, 1)->startOfDay()->addMonth();
        $start = $end->copy()->subYear();
        $totals = $this->getAllContactsQuery($start, $end)
            ->selectRaw('SUBSTR(created_at, 1, 7) as month_key, COUNT(*) as inputs, SUM(is_contacted) as contacted')
            ->groupBy('month_key')->get()->keyBy('month_key');

        return collect(range(0, 11))->map(function ($offset) use ($start, $totals) {
            $date = $start->copy()->addMonths($offset);
            $key = $date->format('Y-m');
            $row = $totals->get($key);

            return [
                'key' => $key, 'label' => $date->locale('id')->translatedFormat('M Y'),
                'input_total' => (int) ($row->inputs ?? 0),
                'contacted_total' => (int) ($row->contacted ?? 0),
            ];
        });
    }

    private function buildMonthlyMap(Collection $rows): Collection
    {
        return $rows->mapWithKeys(function ($row) {
            $key = sprintf('%04d-%02d', (int) $row->year, (int) $row->month);

            return [$key => (int) $row->total_count];
        });
    }

    private function buildMainTargetData(int $contacted, int $target = User::TARGET_LEADER): array
    {
        return [
            'target' => $target,
            'contacted' => $contacted,
            'remaining' => max($target - $contacted, 0),
            'progress' => $target > 0
                ? min(100, (int) round(($contacted / $target) * 100))
                : 0,
        ];
    }

    private function buildLeaderStats(int $contacts, int $contacted, int $subLeadersCount, int $progress, int $target = User::TARGET_LEADER, int $contactsThisMonth = 0): array
    {
        return [
            'contacts' => $contacts,
            'contacts_this_month' => $contactsThisMonth,
            'contacted' => $contacted,
            'sub_leaders' => $subLeadersCount,
            'target' => $target,
            'progress' => $progress,
        ];
    }

    private function buildDateLabels(int $days): Collection
    {
        return collect(range($days - 1, 0))
            ->map(fn (int $offset) => now()->subDays($offset)->format('Y-m-d'));
    }

    private function formatDailyLabels(Collection $dateLabels): array
    {
        return $dateLabels->map(fn (string $date) => Carbon::parse($date)->translatedFormat('d M'))->all();
    }

    private function pluckDailyCounts($query, string|Expression $dateColumn, Collection $dateLabels): array
    {
        $dateColumnSql = $this->expressionToString($dateColumn);

        $dailyCounts = $query
            ->whereBetween($dateColumn, [$dateLabels->first().' 00:00:00', now()->endOfDay()])
            ->selectRaw("DATE({$dateColumnSql}) as date, COUNT(*) as total")
            ->groupBy('date')
            ->pluck('total', 'date');

        return $dateLabels->map(fn (string $date) => (int) ($dailyCounts[$date] ?? 0))->all();
    }

    private function expressionToString(string|Expression $column): string
    {
        if ($column instanceof Expression) {
            return $column->getValue(DB::connection()->getQueryGrammar());
        }

        return $column;
    }

    private function buildDailyTargetData(int $target, int $length): array
    {
        return array_fill(0, $length, $target);
    }

    private function getSelectedMonth(Request $request): string
    {
        $request->validate(['leader_chart_month' => ['nullable', 'date_format:Y-m']]);

        return $request->input('leader_chart_month') ?: now()->format('Y-m');
    }

    private function getLeaderChartDate(Request $request): string
    {
        $request->validate(['leader_chart_date' => ['nullable', 'date_format:Y-m-d']]);

        return $request->input('leader_chart_date') ?: now()->format('Y-m-d');
    }

    private function getSubLeaderChartDate(Request $request): string
    {
        $request->validate(['sub_leader_chart_date' => ['nullable', 'date_format:Y-m-d']]);

        return $request->input('sub_leader_chart_date') ?: now()->format('Y-m-d');
    }

    private function parseYearAndMonth(string $selectedMonth): array
    {
        [$year, $month] = explode('-', $selectedMonth);

        return [(int) $year, (int) $month];
    }

    private function contactAuthors()
    {
        $columns = ['input_by', 'sub_leader_id'];
        $authors = DB::table('contacts')->select($columns)
            ->unionAll(DB::table('contact_histories')->select($columns));

        return DB::query()->fromSub($authors, 'authors');
    }

    private function getAllContactsQuery(?Carbon $start = null, ?Carbon $end = null)
    {
        $liveId = DB::getDriverName() === 'sqlite' ? "'live:' || id" : "CONCAT('live:', id)";
        $archiveId = DB::getDriverName() === 'sqlite' ? "'archive:' || id" : "CONCAT('archive:', id)";
        $contacts = DB::table('contacts')->selectRaw("{$liveId} as id")
            ->selectRaw('CASE WHEN is_contacted = 1 OR EXISTS (SELECT 1 FROM contact_channel_histories h WHERE h.contact_id = contacts.id AND h.is_contacted = 1) OR EXISTS (SELECT 1 FROM marketing_activities a WHERE a.team_id = contacts.team_id AND a.normalized_phone = contacts.normalized_phone AND a.is_contacted = 1) THEN 1 ELSE 0 END as is_contacted')
            ->addSelect('created_at', 'status_updated_at', 'contacted_at', 'sub_leader_id', 'leader_id', 'contacted_by_leader_id', 'status_updated_by', 'team_id', 'period_key', 'marketing_channel', 'input_by');
        $histories = DB::table('contact_histories')->selectRaw("{$archiveId} as id")
            ->selectRaw('CASE WHEN is_contacted = 1 OR EXISTS (SELECT 1 FROM marketing_activities a WHERE a.team_id = contact_histories.team_id AND a.normalized_phone = contact_histories.normalized_phone AND a.is_contacted = 1) THEN 1 ELSE 0 END as is_contacted')
            ->addSelect('original_created_at as created_at', 'status_updated_at', 'contacted_at', 'sub_leader_id', 'leader_id', 'contacted_by_leader_id', 'status_updated_by', 'team_id', 'period_key', 'marketing_channel', 'input_by');

        if ($start !== null && $end !== null) {
            $contacts->where('created_at', '>=', $start)->where('created_at', '<', $end);
            $histories->where('original_created_at', '>=', $start)->where('original_created_at', '<', $end);
        }

        return DB::query()->fromSub($contacts->unionAll($histories), 'contacts');
    }

    private function emptyPayload(): array
    {
        return [
            'stats' => [],
            'meta' => [],
            'leaderComparisonData' => collect(),
            'topmatchComparisonData' => collect(),
            'kerjaMalamComparisonData' => collect(),
            'subLeaderComparisonData' => collect(),
            'assistantChartData' => [],
            'mainTargetData' => [
                'target' => 0,
                'contacted' => 0,
                'remaining' => 0,
                'progress' => 0,
            ],
            'mainDailyData' => [],
            'mainDailyTargetData' => [],
            'assistantDailyData' => [],
            'assistantDailyTargetData' => [],
            'subLeaderDailyData' => [],
            'subLeaderDailyTargetData' => [],
            'monthlyTotalsData' => collect(),
            'selectedMonth' => null,
            'leaderChartDate' => null,
            'subLeaderChartDate' => null,
        ];
    }
}
