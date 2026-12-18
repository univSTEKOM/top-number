<?php

namespace App\Services;

use App\Models\MarketingActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ActivitySummaryService
{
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
}
