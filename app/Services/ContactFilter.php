<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\ContactHistory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

final class ContactFilter
{
    private function __construct() {}

    public static function leaderStock(Request $request): array
    {
        $user = $request->user();
        $filters = self::resolveDateFilter($request);
        $uiFilters = self::resolveUiFilters($request);
        $selected = $request->integer('sub_leader_id') ?: null;
        if ($selected && ! self::stockAssistants($user)->whereKey($selected)->exists()) {
            $selected = null;
        }

        return [self::leaderStockQuery($user, $filters, $uiFilters, $selected), $filters, $uiFilters, $selected];
    }

    public static function leaderStockQuery(User $user, array $filters, array $uiFilters, ?int $selected): Builder
    {
        $query = Contact::activeTeamStock($user)->withSharedStatus();
        self::applyDateFilter($query, $filters);
        self::applyListFilters($query, $uiFilters, false);
        if ($selected) {
            $query->where('sub_leader_id', $selected);
        }

        return $query;
    }

    public static function assignedAssistants(int $teamId): Builder
    {
        return User::where('role', User::ROLE_SUB_LEADER)
            ->where(fn ($q) => $q->whereHas('teams', fn ($q) => $q->where('teams.id', $teamId))
                ->orWhere(fn ($q) => $q->whereDoesntHave('teams')->where('team_id', $teamId)));
    }

    public static function stockAssistants(User $user): Builder
    {
        $teamId = $user->stockTeamId();

        return User::where('role', User::ROLE_SUB_LEADER)->where(function (Builder $q) use ($user, $teamId): void {
            if ($teamId === null) {
                $q->whereRaw('1 = 0');

                return;
            }
            $q->whereHas('teams', fn ($q) => $q->where('teams.id', $teamId))
                ->orWhere(fn ($q) => $q->whereDoesntHave('teams')->where('team_id', $teamId))
                ->orWhereHas('contactsEntered', fn ($q) => $q->activeTeamStock($user));
        });
    }

    public static function stockAssistantOptions(User $user, array $filters, array $uiFilters): Collection
    {
        return self::stockAssistants($user)->withCount([
            'contactsEntered as contacts_entered_count' => function (Builder $q) use ($user, $filters, $uiFilters): void {
                $q->activeTeamStock($user);
                self::applyDateFilter($q, $filters);
                self::applyListFilters($q, $uiFilters, false);
            },
        ])->orderBy('name')->get();
    }

    /**
     * @return array{period: string, start_date: string|null, end_date: string|null}
     */
    public static function resolveDateFilter(Request $request): array
    {
        $validated = $request->validate([
            'period' => ['nullable', 'in:all,7d,30d,custom'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);

        return [
            'period' => (string) ($validated['period'] ?? 'all'),
            'start_date' => isset($validated['start_date']) ? (string) $validated['start_date'] : null,
            'end_date' => isset($validated['end_date']) ? (string) $validated['end_date'] : null,
        ];
    }

    /**
     * @return array{q: string|null, city: string|null, status: string, per_page: int}
     */
    public static function resolveUiFilters(Request $request): array
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,contacted,uncontacted'],
            'per_page' => ['nullable', 'in:10,20,50,100'],
        ]);

        return [
            'q' => isset($validated['q']) ? trim((string) $validated['q']) : null,
            'city' => isset($validated['city']) && trim((string) $validated['city']) !== '' ? trim((string) $validated['city']) : null,
            'status' => (string) ($validated['status'] ?? 'all'),
            'per_page' => (int) ($validated['per_page'] ?? 20),
        ];
    }

    public static function applyDateFilter(Builder $query, array $filters): void
    {
        $period = $filters['period'] ?? 'all';

        if ($period === '7d') {
            $query->where('created_at', '>=', now()->subDays(6)->startOfDay());

            return;
        }

        if ($period === '30d') {
            $query->where('created_at', '>=', now()->subDays(29)->startOfDay());

            return;
        }

        if ($period === 'custom') {
            $startDate = $filters['start_date'] ? Carbon::parse($filters['start_date'])->startOfDay() : null;
            $endDate = $filters['end_date'] ? Carbon::parse($filters['end_date'])->endOfDay() : null;

            if ($startDate && $endDate) {
                $query->whereBetween('created_at', [$startDate, $endDate]);

                return;
            }

            if ($startDate) {
                $query->where('created_at', '>=', $startDate);
            }

            if ($endDate) {
                $query->where('created_at', '<=', $endDate);
            }
        }
    }

    /**
     * @param  bool  $includeLeaderSearch  Whether to search by leader name (omit when already scoped to one leader)
     */
    public static function applyListFilters(Builder $query, array $uiFilters, bool $includeLeaderSearch = true): void
    {
        if (! empty($uiFilters['q'])) {
            $keyword = $uiFilters['q'];
            $query->where(function (Builder $builder) use ($keyword, $includeLeaderSearch): void {
                $builder
                    ->where('contact_name', 'like', "%{$keyword}%")
                    ->orWhere('phone', 'like', "%{$keyword}%")
                    ->orWhere('city', 'like', "%{$keyword}%")
                    ->orWhereHas('subLeader', fn (Builder $q) => $q->where('name', 'like', "%{$keyword}%"));

                if ($includeLeaderSearch) {
                    $builder->orWhereHas('leader', fn (Builder $q) => $q->where('name', 'like', "%{$keyword}%"));
                }
            });
        }

        if (! empty($uiFilters['city'])) {
            $query->where('city', $uiFilters['city']);
        }

        if (($uiFilters['status'] ?? 'all') === 'contacted') {
            $query->sharedContacted();
        }

        if (($uiFilters['status'] ?? 'all') === 'uncontacted') {
            $query->sharedUncontacted();
        }
    }

    public static function leaderArchive(Request $request): array
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'archive_period' => ['nullable', 'string', 'max:7', 'regex:/^\d{4}-\d{2}$/'],
            'sub_leader_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'in:10,20,50,100'],
        ]);

        $filters = [
            'q' => isset($validated['q']) ? trim((string) $validated['q']) : null,
            'archive_period' => $validated['archive_period'] ?? null,
            'sub_leader_id' => isset($validated['sub_leader_id']) ? (int) $validated['sub_leader_id'] : null,
            'per_page' => (int) ($validated['per_page'] ?? 20),
        ];

        return [self::leaderArchiveQuery($request->user(), $filters), $filters];
    }

    public static function leaderArchiveQuery(User $user, array $filters): Builder
    {
        ['q' => $q, 'archive_period' => $archivePeriod, 'sub_leader_id' => $subLeaderId] = $filters;
        $query = ContactHistory::query()->withSharedStatus()
            ->with(['subLeader:id,name', 'inputBy:id,name', 'activities' => fn ($query) => $query->where('team_id', $user->stockTeamId() ?? 0)])
            ->orderByDesc('archive_period')
            ->orderByDesc('id');

        $query->where('team_id', $user->stockTeamId() ?? 0);

        // Search by name or phone
        if ($q !== null && $q !== '') {
            $query->where(function (Builder $builder) use ($q): void {
                $builder
                    ->where('contact_name', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%")
                    ->orWhere('normalized_phone', 'like', "%{$q}%");
            });
        }

        // Filter by archive period
        if ($archivePeriod !== null && $archivePeriod !== '') {
            $query->where('archive_period', $archivePeriod);
        }

        // Filter by sub-leader
        if ($subLeaderId !== null && $subLeaderId > 0) {
            $query->where('sub_leader_id', $subLeaderId);
        }

        return $query;
    }
}
