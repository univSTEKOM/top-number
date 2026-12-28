<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['requester_id', 'recipient_id', 'requester_team_id', 'recipient_team_id', 'amount', 'message', 'status', 'response_message', 'responded_at', 'responded_by_id'])]
class NumberRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected function casts(): array
    {
        return [
            'responded_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function requesterTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'requester_team_id');
    }

    public function recipientTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'recipient_team_id');
    }

    public function respondedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responded_by_id');
    }

    public function canRespond(User $user): bool
    {
        return $this->isPending()
            && $user->isLeader()
            && $user->hasValidMarketingAssignment()
            && $user->team_id
            && $this->requester_team_id
            && $this->recipient_team_id
            && (int) $user->team_id === (int) $this->recipient_team_id
            && (int) $this->requester_team_id !== (int) $this->recipient_team_id
            && (int) $user->id !== (int) $this->requester_id;
    }

    public function scopeForLeader(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $query) use ($user): void {
            $query->where('requester_id', $user->id);
            if ($user->team_id) {
                $query->orWhere('requester_team_id', $user->team_id)
                    ->orWhere('recipient_team_id', $user->team_id);
            }
        });
    }

    public function logs(): HasMany
    {
        return $this->hasMany(NumberRequestLog::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }
}
