<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['id', 'user_id', 'actor_id', 'team_id', 'actor_name', 'marketing_channel', 'status', 'copied_at', 'clipboard_uncertain', 'needs_review', 'review_reason', 'last_attempt_at', 'last_retry_at', 'attempt_count', 'completed_attempt_id'])]
class ContactCopyBatch extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['copied_at' => 'datetime', 'clipboard_uncertain' => 'boolean', 'needs_review' => 'boolean', 'last_attempt_at' => 'datetime', 'last_retry_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ContactCopyItem::class, 'batch_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ContactCopyAttempt::class, 'batch_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(CopyBatchEvent::class, 'batch_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeUnresolved($query)
    {
        return $query->whereIn('status', ['prepared', 'review']);
    }

    public function scopePendingForLeader($query, User $user)
    {
        return $query->where('user_id', $user->id)->where('team_id', $user->stockTeamId() ?? 0)
            ->unresolved()->with('items')->orderBy('created_at');
    }
}
