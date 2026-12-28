<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\MarketingActivity;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ActivitySummaryService
{
    public function assistantInputs(User $leader): Builder
    {
        abort_unless($leader->isLeader() && $leader->hasValidMarketingAssignment(), 403);
        $teamId = $leader->stockTeamId();
        $columns = ['contact_name', 'phone', 'city', 'marketing_channel', 'sub_leader_id'];
        $recordKey = fn (string $prefix) => DB::getDriverName() === 'sqlite'
            ? "'{$prefix}:' || id" : "CONCAT('{$prefix}:', id)";

        $live = DB::table('contacts')->where('team_id', $teamId)->select($columns)
            ->selectRaw($recordKey('live').' as id, created_at, COALESCE(input_by, sub_leader_id) as assistant_id, 0 as is_archived');
        $archive = DB::table('contact_histories')->where('team_id', $teamId)->select($columns)
            ->selectRaw($recordKey('archive').' as id, original_created_at as created_at, COALESCE(input_by, sub_leader_id) as assistant_id, 1 as is_archived');

        return Contact::query()->fromSub($live->unionAll($archive), 'contacts')
            ->withCasts(['id' => 'string'])
            ->leftJoin('users as authors', 'authors.id', '=', 'contacts.assistant_id')
            ->where(fn ($query) => $query->whereColumn('contacts.assistant_id', 'contacts.sub_leader_id')
                ->orWhere('authors.role', User::ROLE_SUB_LEADER))
            ->select('contacts.*', 'authors.name as assistant_name');
    }

    public function ranking(Builder $query): Collection
    {
        $identity = MarketingActivity::actorIdentitySql();

        return $query->selectRaw($identity.' as identity, MAX(actor_id) as actor_id, MAX(user_id) as live_user_id, MAX(id) as activity_id, MAX(actor_name) as actor_name, COUNT(*) as total')
            ->groupBy('identity')->orderByDesc('total')->orderBy('identity')->get()->map(function ($row) {
                $id = $row->actor_id ?? $row->live_user_id;

                return (object) [
                    'identity' => $row->identity, 'actor_id' => $id,
                    'name' => ($row->actor_name ?: 'Pelaku tidak diketahui').' (#'.($id ?? 'aktivitas '.$row->activity_id).')',
                    'contacts_handled_count' => (int) $row->total,
                ];
            });
    }

    public function byAssignment(Builder $query): Collection
    {
        return $query->selectRaw(MarketingActivity::actorIdentitySql().' as identity, MAX(actor_id) as actor_id, MAX(actor_name) as actor_name, team_id, marketing_channel, COUNT(*) as total')
            ->groupBy('identity', 'team_id', 'marketing_channel')->orderByDesc('total')->get();
    }

    public function teamByMonth(int $teamId): Collection
    {
        return MarketingActivity::where('team_id', $teamId)
            ->where('is_contacted', true)->whereNotNull('occurred_at')
            ->selectRaw('SUBSTR(occurred_at, 1, 7) AS month_key')
            ->selectRaw('COUNT(CASE WHEN source = ? THEN 1 END) AS confirmed_count', ['clipboard_copy'])
            ->selectRaw('COUNT(CASE WHEN source = ? THEN 1 END) AS legacy_count', ['legacy_status'])
            ->groupBy('month_key')->orderBy('month_key')->toBase()->get()
            ->map(fn ($month) => [
                'label' => $month->month_key,
                'count' => (int) $month->confirmed_count,
                'legacy' => (int) $month->legacy_count,
            ]);
    }

    public function reportQuery(Request $request): Builder
    {
        return $this->filteredReport($request->user(), $this->reportFilters($request));
    }

    public function reportFilters(Request $request): array
    {
        return $request->validate([
            'channel' => ['nullable', Rule::in(User::allMarketingChannels())],
            'source' => ['nullable', 'in:clipboard_copy,legacy_status,administrative_hold'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'user_id' => ['nullable', 'integer'],
            'team_id' => ['nullable', 'integer'],
        ]);
    }

    public function filteredReport(User $user, array $filters): Builder
    {
        $query = MarketingActivity::query();
        if (! $user->isSuperAdmin()) {
            abort_unless($user->isLeader() && $user->hasValidMarketingAssignment(), 403);
            $query->where('team_id', $user->stockTeamId() ?? 0);
        } elseif (! empty($filters['team_id'])) {
            $query->where('team_id', $filters['team_id']);
        }
        foreach (['channel' => 'marketing_channel', 'source' => 'source', 'user_id' => 'actor_id'] as $key => $column) {
            if (! empty($filters[$key])) {
                $query->where($column, $filters[$key]);
            }
        }
        if (! empty($filters['start_date'])) {
            $query->where('occurred_at', '>=', Carbon::parse($filters['start_date'])->startOfDay());
        }
        if (! empty($filters['end_date'])) {
            $query->where('occurred_at', '<=', Carbon::parse($filters['end_date'])->endOfDay());
        }

        return $query;
    }
}
