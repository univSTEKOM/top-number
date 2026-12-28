<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

#[Fillable(['activity_key', 'source', 'original_contact_id', 'team_id', 'user_id', 'actor_id', 'actor_name', 'marketing_channel', 'batch_id', 'contact_name', 'phone', 'normalized_phone', 'is_contacted', 'occurred_at', 'legacy_evidence'])]
class MarketingActivity extends Model
{
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ContactCopyBatch::class, 'batch_id');
    }

    public function scopeConfirmedCopies(Builder $query): Builder
    {
        return $query->where('source', 'clipboard_copy')->where('is_contacted', true);
    }

    public function scopeLegacyContacted(Builder $query): Builder
    {
        return $query->where('source', 'legacy_status')->where('is_contacted', true);
    }

    public function scopeForActor(Builder $query, int $actorId): Builder
    {
        return $query->where(fn ($q) => $q->where('actor_id', $actorId)
            ->orWhere(fn ($q) => $q->whereNull('actor_id')->where('user_id', $actorId)));
    }

    /** Snapshot identity, including distinct unattributed records; never group by nullable live FK/name. */
    public static function actorIdentitySql(): string
    {
        $concat = fn ($prefix, $column) => DB::getDriverName() === 'sqlite'
            ? "'{$prefix}' || {$column}" : "CONCAT('{$prefix}', {$column})";

        return 'CASE WHEN actor_id IS NOT NULL THEN '.$concat('actor:', 'actor_id')
            .' WHEN user_id IS NOT NULL THEN '.$concat('actor:', 'user_id')
            .' ELSE '.$concat('activity:', 'id').' END';
    }

    public function actorLabel(): string
    {
        return ($this->actor_name ?: 'Pelaku tidak diketahui').' (#'.($this->actor_id ?? $this->user_id ?? 'aktivitas '.$this->id).')';
    }

    public function visiblePhoneFor(User $user): string
    {
        return $user->isSuperAdmin() || ((int) $this->user_id === (int) $user->id && $this->source === 'clipboard_copy')
            ? $this->phone : '****'.substr($this->phone, -4);
    }

    public function scopeClipboardByLeader(Builder $query, User $user): Builder
    {
        return $query->where('team_id', $user->stockTeamId())
            ->where('user_id', $user->id)->where('source', 'clipboard_copy');
    }

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'is_contacted' => 'boolean', 'review_required' => 'boolean', 'legacy_evidence' => 'array'];
    }
}
