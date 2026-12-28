<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name'])]
class Team extends Model
{
    use HasFactory;

    public function members(): HasMany
    {
        return $this->hasMany(User::class, 'team_id');
    }

    public function leaders(): HasMany
    {
        return $this->members()->where('role', User::ROLE_LEADER);
    }

    public function scopeNumberRequestSources(Builder $query, User $user): Builder
    {
        return $query->where('id', '!=', $user->team_id ?? 0)
            ->whereHas('leaders', fn ($q) => $q->where(fn ($q) => $q->whereIn('marketing_channel', User::allMarketingChannels())->orWhereNull('marketing_channel')));
    }

    public function subLeaders(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'team_user')->where('role', User::ROLE_SUB_LEADER);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class, 'team_id');
    }

    public function contactHistories(): HasMany
    {
        return $this->hasMany(ContactHistory::class, 'team_id');
    }

    public function marketingActivities(): HasMany
    {
        return $this->hasMany(MarketingActivity::class, 'team_id');
    }

    public function incomingNumberRequests(): HasMany
    {
        return $this->hasMany(NumberRequest::class, 'recipient_team_id');
    }

    public function outgoingNumberRequests(): HasMany
    {
        return $this->hasMany(NumberRequest::class, 'requester_team_id');
    }
}
