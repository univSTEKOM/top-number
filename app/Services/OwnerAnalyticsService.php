<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\ContactCopyBatch;
use App\Models\ContactHistory;
use App\Models\MarketingActivity;
use App\Models\NumberRequest;
use App\Models\Team;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OwnerAnalyticsService
{
    public function __construct(
        private ActivitySummaryService $activitySummaryService
    ) {}

    public static function dailyTargetForChannel(?string $channel): int
    {
        return match ($channel) {
            User::MARKETING_CHANNEL_TOPMATCH => User::TARGET_TOPMATCH,
            User::MARKETING_CHANNEL_KERJA_MALAM => User::TARGET_KERJA_MALAM,
            default => User::TARGET_LEADER,
        };
    }

    public static function channelLabel(?string $channel): string
    {
        return match ($channel) {
            User::MARKETING_CHANNEL_TOPMATCH => 'Topmatch',
            User::MARKETING_CHANNEL_KERJA_MALAM => 'Kerja Malam',
            User::MARKETING_CHANNEL_TOPLOKER, null => 'Toploker',
            default => (string) $channel,
        };
    }

    /**
     * Global owner dashboard metrics derived directly from actual database records
     * and existing backend business rules (shared team stock, confirmed copies,
     * rolling reservations, and review flags).
     *
     * @return array<string, mixed>
     */
    public function getDashboardMetrics(): array
    {
        $activePeriod = Contact::activePeriodKey();
        $todayStart = now()->startOfDay();
        $todayEnd = now()->endOfDay();
        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();

        $activeContacts = Contact::query()->count();
        $archivedContacts = ContactHistory::query()->count();
        $activePeriodTotal = Contact::query()->where('period_key', $activePeriod)->count();

        $availableStock = Contact::query()
            ->where('period_key', $activePeriod)
            ->availableForCopy()
            ->count();

        $uncontactedActivePeriod = Contact::query()
            ->where('period_key', $activePeriod)
            ->sharedUncontacted()
            ->count();

        $contactedActivePeriod = Contact::query()
            ->where('period_key', $activePeriod)
            ->sharedContacted()
            ->count();

        $invalidPhoneCount = $this->applyNonCanonicalPhoneCondition(
            Contact::query()->where('period_key', $activePeriod)
        )->count();

        $legacyReviewContactsCount = $this->applyLegacyReviewContactCondition(
            Contact::query()->where('period_key', $activePeriod)
        )->count();

        $invalidOrReviewContactsCount = Contact::query()
            ->where('period_key', $activePeriod)
            ->where(function (Builder $query): void {
                $this->applyNonCanonicalPhoneCondition($query);
                $query->orWhere(fn (Builder $nested) => $this->applyLegacyReviewContactCondition($nested));
            })
            ->count();

        $activityStats = MarketingActivity::query()
            ->selectRaw("
                SUM(CASE WHEN source = 'clipboard_copy' AND is_contacted = 1 THEN 1 ELSE 0 END) as copied_total,
                SUM(CASE WHEN source = 'clipboard_copy' AND is_contacted = 1 AND occurred_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as copied_today,
                SUM(CASE WHEN source = 'clipboard_copy' AND is_contacted = 1 AND occurred_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as copied_this_month,
                SUM(CASE WHEN source = 'legacy_status' AND is_contacted = 1 THEN 1 ELSE 0 END) as legacy_contacted_total,
                SUM(CASE WHEN source = 'administrative_hold' THEN 1 ELSE 0 END) as admin_hold_total
            ", [$todayStart, $todayEnd, $monthStart, $monthEnd])
            ->first();

        $copiedTotal = (int) ($activityStats->copied_total ?? 0);
        $copiedToday = (int) ($activityStats->copied_today ?? 0);
        $copiedThisMonth = (int) ($activityStats->copied_this_month ?? 0);
        $legacyContactedTotal = (int) ($activityStats->legacy_contacted_total ?? 0);
        $adminHoldTotal = (int) ($activityStats->admin_hold_total ?? 0);

        $inputsToday = Contact::query()->whereBetween('created_at', [$todayStart, $todayEnd])->count()
            + ContactHistory::query()->whereBetween('original_created_at', [$todayStart, $todayEnd])->count();

        $requestStats = NumberRequest::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $pendingRequestsCount = (int) ($requestStats[NumberRequest::STATUS_PENDING] ?? 0);
        $approvedRequestsCount = (int) ($requestStats[NumberRequest::STATUS_APPROVED] ?? 0);
        $rejectedRequestsCount = (int) ($requestStats[NumberRequest::STATUS_REJECTED] ?? 0);

        $batchStats = ContactCopyBatch::query()
            ->selectRaw("
                SUM(CASE WHEN status IN ('prepared', 'review') THEN 1 ELSE 0 END) as unresolved_count,
                SUM(CASE WHEN needs_review = 1 THEN 1 ELSE 0 END) as review_count,
                SUM(CASE WHEN status IN ('prepared', 'review') AND clipboard_uncertain = 1 THEN 1 ELSE 0 END) as uncertain_count
            ")
            ->first();

        $unresolvedBatchesCount = (int) ($batchStats->unresolved_count ?? 0);
        $reviewBatchesCount = (int) ($batchStats->review_count ?? 0);
        $uncertainBatchesCount = (int) ($batchStats->uncertain_count ?? 0);

        $userStats = User::query()
            ->selectRaw('
                SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_count,
                SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) as inactive_count,
                SUM(CASE WHEN role = ? THEN 1 ELSE 0 END) as leaders_count,
                SUM(CASE WHEN role = ? THEN 1 ELSE 0 END) as sub_leaders_count
            ', [User::ROLE_LEADER, User::ROLE_SUB_LEADER])
            ->first();

        return [
            'active_period' => $activePeriod,
            'total_contacts' => $activeContacts + $archivedContacts,
            'active_contacts' => $activeContacts,
            'archived_contacts' => $archivedContacts,
            'active_period_contacts' => $activePeriodTotal,
            'available_stock' => $availableStock,
            'uncontacted_contacts' => $uncontactedActivePeriod,
            'contacted_contacts' => $contactedActivePeriod,
            'invalid_phone_contacts' => $invalidPhoneCount,
            'legacy_review_contacts' => $legacyReviewContactsCount,
            'invalid_or_review_contacts' => $invalidOrReviewContactsCount,
            'copied_total' => $copiedTotal,
            'copied_today' => $copiedToday,
            'copied_this_month' => $copiedThisMonth,
            'legacy_contacted_total' => $legacyContactedTotal,
            'admin_hold_total' => $adminHoldTotal,
            'inputs_today' => $inputsToday,
            'pending_requests_count' => $pendingRequestsCount,
            'approved_requests_count' => $approvedRequestsCount,
            'rejected_requests_count' => $rejectedRequestsCount,
            'unresolved_batches_count' => $unresolvedBatchesCount,
            'review_batches_count' => $reviewBatchesCount,
            'uncertain_batches_count' => $uncertainBatchesCount,
            'teams_count' => Team::query()->count(),
            'active_users_count' => (int) ($userStats->active_count ?? 0),
            'inactive_users_count' => (int) ($userStats->inactive_count ?? 0),
            'leaders_count' => (int) ($userStats->leaders_count ?? 0),
            'sub_leaders_count' => (int) ($userStats->sub_leaders_count ?? 0),
        ];
    }

    /**
     * Per-channel performance using confirmed clipboard copies and fixed channel targets.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getChannelPerformance(?Carbon $start = null, ?Carbon $end = null, bool $includeSummaryTotals = true): array
    {
        $start ??= now()->startOfDay();
        $end ??= now()->endOfDay();
        $days = max(1, (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);
        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();

        $periodRows = MarketingActivity::query()
            ->where('is_contacted', true)
            ->whereBetween('occurred_at', [$start, $end])
            ->whereIn('source', ['clipboard_copy', 'legacy_status'])
            ->selectRaw("
                marketing_channel,
                SUM(CASE WHEN source = 'clipboard_copy' THEN 1 ELSE 0 END) as copied_count,
                SUM(CASE WHEN source = 'legacy_status' THEN 1 ELSE 0 END) as legacy_count
            ")
            ->groupBy('marketing_channel')
            ->get()
            ->keyBy('marketing_channel');

        $summaryRows = collect();
        if ($includeSummaryTotals) {
            $summaryRows = MarketingActivity::query()
                ->where('is_contacted', true)
                ->whereIn('source', ['clipboard_copy', 'legacy_status'])
                ->selectRaw("
                    marketing_channel,
                    SUM(CASE WHEN source = 'clipboard_copy' AND occurred_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as copied_month,
                    SUM(CASE WHEN source = 'clipboard_copy' THEN 1 ELSE 0 END) as copied_all_time,
                    SUM(CASE WHEN source = 'legacy_status' THEN 1 ELSE 0 END) as legacy_all_time
                ", [$monthStart, $monthEnd])
                ->groupBy('marketing_channel')
                ->get()
                ->keyBy('marketing_channel');
        }

        $leaders = User::query()
            ->where('role', User::ROLE_LEADER)
            ->where('is_active', true)
            ->get(['id', 'marketing_channel', 'team_id']);

        $results = [];
        foreach (User::allMarketingChannels() as $channel) {
            $dailyTarget = self::dailyTargetForChannel($channel);
            $activeLeaders = $leaders->filter(fn (User $u) => $u->effectiveMarketingChannel() === $channel)->count();
            $periodRow = $periodRows->get($channel);
            $summaryRow = $summaryRows->get($channel);
            $copiedInRange = (int) ($periodRow->copied_count ?? 0);
            $combinedTarget = $activeLeaders * $dailyTarget * $days;

            $results[] = [
                'channel' => $channel,
                'label' => self::channelLabel($channel),
                'daily_target' => $dailyTarget,
                'active_leaders' => $activeLeaders,
                'copied_in_range' => $copiedInRange,
                'copied_this_month' => (int) ($summaryRow->copied_month ?? 0),
                'copied_all_time' => (int) ($summaryRow->copied_all_time ?? 0),
                'legacy_in_range' => (int) ($periodRow->legacy_count ?? 0),
                'legacy_all_time' => (int) ($summaryRow->legacy_all_time ?? 0),
                'combined_target' => $combinedTarget,
                'achievement_pct' => $combinedTarget > 0
                    ? round(($copiedInRange / $combinedTarget) * 100, 1)
                    : 0.0,
            ];
        }

        return $results;
    }

    /**
     * Per-team metrics & performance across live stock, archive, requests, and confirmed copies.
     */
    public function getTeamPerformance(?Carbon $start = null, ?Carbon $end = null): Collection
    {
        $start ??= now()->startOfDay();
        $end ??= now()->endOfDay();
        $activePeriod = Contact::activePeriodKey();
        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();

        $teams = Team::query()->orderBy('name')->get()->keyBy('id');

        $activeTotals = Contact::query()
            ->selectRaw('team_id, COUNT(*) as total')
            ->groupBy('team_id')
            ->pluck('total', 'team_id');

        $periodTotals = Contact::query()
            ->where('period_key', $activePeriod)
            ->selectRaw('team_id, COUNT(*) as total')
            ->groupBy('team_id')
            ->pluck('total', 'team_id');

        $availableTotals = Contact::query()
            ->where('period_key', $activePeriod)
            ->availableForCopy()
            ->selectRaw('team_id, COUNT(*) as total')
            ->groupBy('team_id')
            ->pluck('total', 'team_id');

        $uncontactedTotals = Contact::query()
            ->where('period_key', $activePeriod)
            ->sharedUncontacted()
            ->selectRaw('team_id, COUNT(*) as total')
            ->groupBy('team_id')
            ->pluck('total', 'team_id');

        $contactedTotals = Contact::query()
            ->where('period_key', $activePeriod)
            ->sharedContacted()
            ->selectRaw('team_id, COUNT(*) as total')
            ->groupBy('team_id')
            ->pluck('total', 'team_id');

        $invalidOrReviewTotals = Contact::query()
            ->where('period_key', $activePeriod)
            ->where(function (Builder $query): void {
                $this->applyNonCanonicalPhoneCondition($query);
                $query->orWhere(fn (Builder $nested) => $this->applyLegacyReviewContactCondition($nested));
            })
            ->selectRaw('team_id, COUNT(*) as total')
            ->groupBy('team_id')
            ->pluck('total', 'team_id');

        $archiveTotals = ContactHistory::query()
            ->selectRaw('team_id, COUNT(*) as total')
            ->groupBy('team_id')
            ->pluck('total', 'team_id');

        $copiedRangeTotals = MarketingActivity::confirmedCopies()
            ->whereBetween('occurred_at', [$start, $end])
            ->selectRaw('team_id, COUNT(*) as total')
            ->groupBy('team_id')
            ->pluck('total', 'team_id');

        $copiedMonthTotals = MarketingActivity::confirmedCopies()
            ->whereBetween('occurred_at', [$monthStart, $monthEnd])
            ->selectRaw('team_id, COUNT(*) as total')
            ->groupBy('team_id')
            ->pluck('total', 'team_id');

        $legacyRangeTotals = MarketingActivity::legacyContacted()
            ->whereBetween('occurred_at', [$start, $end])
            ->selectRaw('team_id, COUNT(*) as total')
            ->groupBy('team_id')
            ->pluck('total', 'team_id');

        $pendingIncoming = NumberRequest::query()
            ->where('status', NumberRequest::STATUS_PENDING)
            ->selectRaw('recipient_team_id as team_id, COUNT(*) as total')
            ->groupBy('recipient_team_id')
            ->pluck('total', 'team_id');

        $pendingOutgoing = NumberRequest::query()
            ->where('status', NumberRequest::STATUS_PENDING)
            ->selectRaw('requester_team_id as team_id, COUNT(*) as total')
            ->groupBy('requester_team_id')
            ->pluck('total', 'team_id');

        $leaderCounts = User::query()
            ->where('role', User::ROLE_LEADER)
            ->selectRaw('team_id, COUNT(*) as total')
            ->groupBy('team_id')
            ->pluck('total', 'team_id');

        $assistantPivotMap = DB::table('team_user')
            ->join('users', 'users.id', '=', 'team_user.user_id')
            ->where('users.role', User::ROLE_SUB_LEADER)
            ->get(['team_user.team_id', 'team_user.user_id'])
            ->groupBy('team_id');

        $assistantFallbackMap = User::query()
            ->where('role', User::ROLE_SUB_LEADER)
            ->whereDoesntHave('teams')
            ->whereNotNull('team_id')
            ->get(['id', 'team_id'])
            ->groupBy('team_id');

        $allTeamIds = collect($teams->keys())
            ->merge($activeTotals->keys())
            ->merge($archiveTotals->keys())
            ->merge($copiedRangeTotals->keys())
            ->merge($copiedMonthTotals->keys())
            ->merge($legacyRangeTotals->keys())
            ->unique(fn ($id) => $id === null ? '__null__' : (int) $id)
            ->values();

        return $allTeamIds->map(function ($teamId) use (
            $teams,
            $activeTotals,
            $periodTotals,
            $availableTotals,
            $uncontactedTotals,
            $contactedTotals,
            $invalidOrReviewTotals,
            $archiveTotals,
            $copiedRangeTotals,
            $copiedMonthTotals,
            $legacyRangeTotals,
            $pendingIncoming,
            $pendingOutgoing,
            $leaderCounts,
            $assistantPivotMap,
            $assistantFallbackMap
        ) {
            $key = $teamId === null ? '' : $teamId;
            $team = $teamId ? $teams->get($teamId) : null;
            $assistantsCount = $teamId
                ? $assistantPivotMap->get($teamId, collect())->pluck('user_id')
                    ->merge($assistantFallbackMap->get($teamId, collect())->pluck('id'))
                    ->unique()
                    ->count()
                : 0;

            $activeCount = (int) ($activeTotals->get($key) ?? $activeTotals->get($teamId) ?? 0);
            $archiveCount = (int) ($archiveTotals->get($key) ?? $archiveTotals->get($teamId) ?? 0);

            return [
                'team_id' => $teamId !== null ? (int) $teamId : null,
                'team_name' => $team?->name ?? ($teamId ? 'Tim Historis #'.$teamId : 'Tanpa Tim'),
                'is_active_team' => $team !== null,
                'leaders_count' => (int) ($leaderCounts->get($key) ?? $leaderCounts->get($teamId) ?? 0),
                'assistants_count' => $assistantsCount,
                'active_contacts' => $activeCount,
                'active_period_contacts' => (int) ($periodTotals->get($key) ?? $periodTotals->get($teamId) ?? 0),
                'archived_contacts' => $archiveCount,
                'total_contacts' => $activeCount + $archiveCount,
                'available_stock' => (int) ($availableTotals->get($key) ?? $availableTotals->get($teamId) ?? 0),
                'uncontacted' => (int) ($uncontactedTotals->get($key) ?? $uncontactedTotals->get($teamId) ?? 0),
                'contacted' => (int) ($contactedTotals->get($key) ?? $contactedTotals->get($teamId) ?? 0),
                'invalid_or_review' => (int) ($invalidOrReviewTotals->get($key) ?? $invalidOrReviewTotals->get($teamId) ?? 0),
                'copied_in_range' => (int) ($copiedRangeTotals->get($key) ?? $copiedRangeTotals->get($teamId) ?? 0),
                'copied_this_month' => (int) ($copiedMonthTotals->get($key) ?? $copiedMonthTotals->get($teamId) ?? 0),
                'legacy_in_range' => (int) ($legacyRangeTotals->get($key) ?? $legacyRangeTotals->get($teamId) ?? 0),
                'pending_incoming' => (int) ($pendingIncoming->get($key) ?? $pendingIncoming->get($teamId) ?? 0),
                'pending_outgoing' => (int) ($pendingOutgoing->get($key) ?? $pendingOutgoing->get($teamId) ?? 0),
            ];
        })->sortBy([
            ['is_active_team', 'desc'],
            ['copied_in_range', 'desc'],
            ['team_name', 'asc'],
        ])->values();
    }

    /**
     * Marketing Utama ranking & target achievement using immutable activity snapshots.
     * Reassigning or deleting an account never alters historical snapshot attribution.
     */
    public function getLeaderPerformance(
        ?Carbon $start = null,
        ?Carbon $end = null,
        ?int $teamId = null,
        ?string $channel = null,
        ?int $actorId = null
    ): Collection {
        $start ??= now()->startOfDay();
        $end ??= now()->endOfDay();
        $days = max(1, (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);

        $applyScope = fn (Builder $query): Builder => $query
            ->whereBetween('occurred_at', [$start, $end])
            ->when($teamId, fn (Builder $q) => $q->where('team_id', $teamId))
            ->when($channel, fn (Builder $q) => $q->where('marketing_channel', $channel))
            ->when($actorId, fn (Builder $q) => $q->forActor($actorId));

        $snapshotRows = $this->activitySummaryService->byAssignment($applyScope(MarketingActivity::confirmedCopies()));
        $legacyRows = $this->activitySummaryService->byAssignment($applyScope(MarketingActivity::legacyContacted()));
        $teams = Team::query()->pluck('name', 'id');

        $combined = collect();
        $rowKey = fn ($row): string => $row->identity.':'.($row->team_id ?? '').':'.$row->marketing_channel;

        foreach ($snapshotRows as $row) {
            $combined->put($rowKey($row), [
                'identity' => $row->identity,
                'actor_id' => $row->actor_id ? (int) $row->actor_id : null,
                'actor_name' => $row->actor_name,
                'team_id' => $row->team_id ? (int) $row->team_id : null,
                'channel' => $row->marketing_channel,
                'copied' => (int) $row->total,
                'legacy_contacted' => 0,
            ]);
        }

        foreach ($legacyRows as $row) {
            $k = $rowKey($row);
            $existing = $combined->get($k);
            if ($existing) {
                $existing['legacy_contacted'] = (int) $row->total;
                $combined->put($k, $existing);
            } else {
                $combined->put($k, [
                    'identity' => $row->identity,
                    'actor_id' => $row->actor_id ? (int) $row->actor_id : null,
                    'actor_name' => $row->actor_name,
                    'team_id' => $row->team_id ? (int) $row->team_id : null,
                    'channel' => $row->marketing_channel,
                    'copied' => 0,
                    'legacy_contacted' => (int) $row->total,
                ]);
            }
        }

        $rows = $combined->values()->map(function (array $item) use ($days, $teams) {
            $target = self::dailyTargetForChannel($item['channel']) * $days;
            $copied = $item['copied'];
            $id = $item['actor_id'];

            return [
                'identity' => $item['identity'],
                'actor_id' => $id,
                'actor_name' => ($item['actor_name'] ?: 'Pelaku tidak diketahui').($id ? ' (#'.$id.')' : ''),
                'team_id' => $item['team_id'],
                'team_name' => $item['team_id'] ? ($teams[$item['team_id']] ?? 'Tim Historis #'.$item['team_id']) : 'Tanpa Tim',
                'channel' => $item['channel'],
                'channel_label' => self::channelLabel($item['channel']),
                'daily_target' => self::dailyTargetForChannel($item['channel']),
                'period_target' => $target,
                'copied' => $copied,
                'legacy_contacted' => $item['legacy_contacted'],
                'achievement_pct' => $target > 0 ? round(($copied / $target) * 100, 1) : 0.0,
                'is_zero_activity' => $copied === 0 && $item['legacy_contacted'] === 0,
            ];
        });

        // Include active Marketing Utama accounts with zero activity in the selected window
        // so Owner also sees underperforming or idle accounts dynamically.
        $activeLeaders = User::query()
            ->where('role', User::ROLE_LEADER)
            ->when($teamId, fn (Builder $q) => $q->where('team_id', $teamId))
            ->when($actorId, fn (Builder $q) => $q->where('id', $actorId))
            ->with('team:id,name')
            ->orderBy('name')
            ->get()
            ->filter(function (User $leader) use ($channel): bool {
                if ($channel === null) {
                    return true;
                }

                return $leader->effectiveMarketingChannel() === $channel;
            });

        $existingKeys = $rows->map(fn ($r) => ($r['actor_id'] ?? '').':'.$r['team_id'].':'.$r['channel'])->flip();

        foreach ($activeLeaders as $leader) {
            $effectiveChannel = $leader->effectiveMarketingChannel();
            $key = $leader->id.':'.$leader->team_id.':'.$effectiveChannel;
            if (! $existingKeys->has($key)) {
                $dailyTarget = $leader->getDailyTarget();
                $rows->push([
                    'identity' => 'actor:'.$leader->id,
                    'actor_id' => $leader->id,
                    'actor_name' => $leader->name.' (#'.$leader->id.')'.(! $leader->isActive() ? ' [Nonaktif]' : ''),
                    'team_id' => $leader->team_id,
                    'team_name' => $leader->team?->name ?? 'Tanpa Tim',
                    'channel' => $effectiveChannel,
                    'channel_label' => self::channelLabel($effectiveChannel),
                    'daily_target' => $dailyTarget,
                    'period_target' => $dailyTarget * $days,
                    'copied' => 0,
                    'legacy_contacted' => 0,
                    'achievement_pct' => 0.0,
                    'is_zero_activity' => true,
                ]);
            }
        }

        return $rows->sortBy([
            ['copied', 'desc'],
            ['legacy_contacted', 'desc'],
            ['achievement_pct', 'desc'],
            ['actor_name', 'asc'],
        ])->values()->map(function ($row, $index) {
            $row['rank'] = $index + 1;

            return $row;
        });
    }

    /**
     * Asisten Marketing input performance across active and archived cohorts.
     */
    public function getAssistantPerformance(
        ?Carbon $start = null,
        ?Carbon $end = null,
        ?int $teamId = null,
        ?string $channel = null,
        ?int $assistantId = null
    ): Collection {
        $start ??= now()->startOfDay();
        $end ??= now()->endOfDay();
        $days = max(1, (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1);

        $live = DB::table('contacts')
            ->whereBetween('created_at', [$start, $end])
            ->when($teamId, fn ($q) => $q->where('team_id', $teamId))
            ->when($channel, fn ($q) => $q->where('marketing_channel', $channel))
            ->selectRaw('COALESCE(input_by, sub_leader_id) as author_id, COUNT(*) as total, SUM(CASE WHEN is_contacted = 1 THEN 1 ELSE 0 END) as contacted')
            ->groupBy('author_id');

        $archive = DB::table('contact_histories')
            ->whereBetween('original_created_at', [$start, $end])
            ->when($teamId, fn ($q) => $q->where('team_id', $teamId))
            ->when($channel, fn ($q) => $q->where('marketing_channel', $channel))
            ->selectRaw('COALESCE(input_by, sub_leader_id) as author_id, COUNT(*) as total, SUM(CASE WHEN is_contacted = 1 THEN 1 ELSE 0 END) as contacted')
            ->groupBy('author_id');

        $union = DB::query()->fromSub($live->unionAll($archive), 'cohort')
            ->selectRaw('author_id, SUM(total) as total_inputs, SUM(contacted) as contacted_inputs')
            ->groupBy('author_id')
            ->get()
            ->keyBy('author_id');

        $assistants = User::query()
            ->where('role', User::ROLE_SUB_LEADER)
            ->when($assistantId, fn (Builder $q) => $q->where('id', $assistantId))
            ->when($teamId, fn (Builder $q) => $q->where(fn (Builder $sub) => $sub
                ->whereHas('teams', fn (Builder $t) => $t->where('teams.id', $teamId))
                ->orWhere(fn (Builder $fb) => $fb->whereDoesntHave('teams')->where('team_id', $teamId))))
            ->with(['teams:id,name', 'team:id,name'])
            ->orderBy('name')
            ->get()
            ->filter(fn (User $u) => $channel === null || $u->effectiveMarketingChannel() === $channel);

        $periodTarget = User::TARGET_SUB_LEADER * $days;

        return $assistants->map(function (User $assistant) use ($union, $periodTarget) {
            $row = $union->get($assistant->id);
            $inputs = (int) ($row->total_inputs ?? 0);
            $contacted = (int) ($row->contacted_inputs ?? 0);
            $teamNames = $assistant->teams->isNotEmpty()
                ? $assistant->teams->pluck('name')->implode(', ')
                : ($assistant->team?->name ?? 'Tanpa Tim');

            return [
                'assistant_id' => $assistant->id,
                'name' => $assistant->name.' (#'.$assistant->id.')'.(! $assistant->isActive() ? ' [Nonaktif]' : ''),
                'team_names' => $teamNames,
                'channel' => $assistant->effectiveMarketingChannel(),
                'channel_label' => self::channelLabel($assistant->effectiveMarketingChannel()),
                'daily_target' => User::TARGET_SUB_LEADER,
                'period_target' => $periodTarget,
                'total_inputs' => $inputs,
                'contacted_inputs' => $contacted,
                'achievement_pct' => $periodTarget > 0 ? round(($inputs / $periodTarget) * 100, 1) : 0.0,
            ];
        })->sortBy([
            ['total_inputs', 'desc'],
            ['name', 'asc'],
        ])->values()->map(function ($row, $index) {
            $row['rank'] = $index + 1;

            return $row;
        });
    }

    /**
     * Daily confirmed copy & input trend for the last N days.
     *
     * @return array{labels:array<int,string>,copies:array<int,int>,toploker:array<int,int>,topmatch:array<int,int>,kerja_malam:array<int,int>,inputs:array<int,int>}
     */
    public function getDailyActivityTrend(int $days = 14): array
    {
        $days = max(1, min(60, $days));
        $dates = collect(range($days - 1, 0))->map(fn (int $offset) => now()->subDays($offset)->format('Y-m-d'));
        $start = Carbon::parse($dates->first())->startOfDay();
        $end = now()->endOfDay();

        $copyRows = MarketingActivity::confirmedCopies()
            ->whereBetween('occurred_at', [$start, $end])
            ->selectRaw('DATE(occurred_at) as day, marketing_channel, COUNT(*) as total')
            ->groupBy('day', 'marketing_channel')
            ->get();

        $copyMap = [];
        foreach ($copyRows as $row) {
            $copyMap[$row->day][$row->marketing_channel] = (int) $row->total;
        }

        $liveInputs = Contact::query()
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $archiveInputs = ContactHistory::query()
            ->whereBetween('original_created_at', [$start, $end])
            ->selectRaw('DATE(original_created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $labels = [];
        $copies = [];
        $toploker = [];
        $topmatch = [];
        $kerjaMalam = [];
        $inputs = [];

        foreach ($dates as $date) {
            $labels[] = Carbon::parse($date)->translatedFormat('d M');
            $tl = $copyMap[$date][User::MARKETING_CHANNEL_TOPLOKER] ?? 0;
            $tm = $copyMap[$date][User::MARKETING_CHANNEL_TOPMATCH] ?? 0;
            $km = $copyMap[$date][User::MARKETING_CHANNEL_KERJA_MALAM] ?? 0;
            $toploker[] = $tl;
            $topmatch[] = $tm;
            $kerjaMalam[] = $km;
            $copies[] = $tl + $tm + $km;
            $inputs[] = (int) ($liveInputs[$date] ?? 0) + (int) ($archiveInputs[$date] ?? 0);
        }

        return [
            'labels' => $labels,
            'copies' => $copies,
            'toploker' => $toploker,
            'topmatch' => $topmatch,
            'kerja_malam' => $kerjaMalam,
            'inputs' => $inputs,
        ];
    }

    private function applyNonCanonicalPhoneCondition(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->whereNull('contacts.normalized_phone')
                ->orWhereColumn('contacts.phone', '!=', 'contacts.normalized_phone')
                ->orWhereRaw('LENGTH(contacts.phone) != LENGTH(contacts.normalized_phone)')
                ->orWhere('contacts.normalized_phone', 'not like', '62%')
                ->orWhereRaw('LENGTH(contacts.normalized_phone) NOT BETWEEN 10 AND 15')
                ->orWhereRaw(DB::getDriverName() === 'sqlite'
                    ? "contacts.normalized_phone GLOB '*[^0-9]*'"
                    : "contacts.normalized_phone REGEXP '[^0-9]'");
        });
    }

    private function applyLegacyReviewContactCondition(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($q) => $q->selectRaw('1')
            ->from('marketing_activities as va')
            ->whereColumn('va.original_contact_id', 'contacts.id')
            ->where('va.source', 'clipboard_copy'))
            ->where(function (Builder $q): void {
                $q->whereExists(fn ($sub) => $sub->selectRaw('1')
                    ->from('marketing_activities as ra')
                    ->whereColumn('ra.team_id', 'contacts.team_id')
                    ->whereColumn('ra.normalized_phone', 'contacts.normalized_phone')
                    ->where('ra.review_required', true))
                    ->orWhere(fn (Builder $c) => $c->where('contacts.is_contacted', true)->where('contacts.status', '!=', Contact::STATUS_CONTACTED))
                    ->orWhere(fn (Builder $c) => $c->where('contacts.is_contacted', false)->where(fn (Builder $x) => $x
                        ->where('contacts.status', Contact::STATUS_CONTACTED)
                        ->orWhereNotNull('contacts.contacted_at')
                        ->orWhereNotNull('contacts.contacted_by_leader_id')))
                    ->orWhereExists(fn ($h) => $h->selectRaw('1')
                        ->from('contact_channel_histories as cch')
                        ->whereColumn('cch.contact_id', 'contacts.id')
                        ->whereColumn('cch.is_contacted', '!=', 'contacts.is_contacted'));
            });
    }
}
