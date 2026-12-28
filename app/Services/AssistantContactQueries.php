<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\ContactHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AssistantContactQueries
{
    public function active(User $assistant): Builder
    {
        return $this->owned(Contact::query(), $assistant)
            ->where('period_key', Contact::activePeriodKey())
            ->where(function (Builder $query) use ($assistant): void {
                $query->where('marketing_channel', $assistant->effectiveMarketingChannel());
                if ($assistant->isToploker()) {
                    $query->orWhereNull('marketing_channel');
                }
            });
    }

    public function archive(User $assistant): Builder
    {
        return $this->owned(ContactHistory::query(), $assistant);
    }

    private function owned(Builder $query, User $assistant): Builder
    {
        return $query->whereRaw('COALESCE(input_by, sub_leader_id) = ?', [$assistant->id])
            ->whereIn('team_id', $assistant->inputTeamIds());
    }
}
