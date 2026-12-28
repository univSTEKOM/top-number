<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'contact_id',
    'contact_name',
    'city',
    'phone',
    'normalized_phone',
    'period_key',
    'team_id',
    'marketing_channel',
    'sub_leader_id',
    'leader_id',
    'input_by',
    'status',
    'is_contacted',
    'status_updated_by',
    'status_updated_at',
    'contacted_at',
    'contacted_by_leader_id',
    'archive_period',
    'archived_at',
    'original_created_at',
])]
class ContactHistory extends Model
{
    protected function casts(): array
    {
        return [
            'contacted_at' => 'datetime',
            'status_updated_at' => 'datetime',
            'archived_at' => 'datetime',
            'original_created_at' => 'datetime',
            'is_contacted' => 'boolean',
        ];
    }

    public function subLeader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sub_leader_id');
    }

    public function leader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leader_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_id');
    }

    public function inputBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'input_by');
    }

    public function statusUpdatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_updated_by');
    }

    public function statusLabel(): string
    {
        if ($this->requiresLegacyReview()) {
            return 'Perlu tinjauan status lama';
        }

        return $this->isSharedContacted()
            ? 'Sudah Dihubungi / bukti tersimpan' : 'Belum Dihubungi';
    }

    public function isSharedContacted(): bool
    {
        return (bool) $this->is_contacted || (bool) $this->phone_contacted
            || ($this->relationLoaded('activities') && $this->activities->contains('is_contacted', true));
    }

    public function requiresLegacyReview(): bool
    {
        return (bool) $this->legacy_review || ($this->status === Contact::STATUS_CONTACTED) !== (bool) $this->is_contacted;
    }

    public function scopeWithSharedStatus(Builder $query, bool $includeOriginalContactEvidence = false): Builder
    {
        return $query->select('contact_histories.*')
            ->selectSub(fn ($q) => $q->from('marketing_activities as a')->selectRaw('COUNT(*)')
                ->whereColumn('a.team_id', 'contact_histories.team_id')
                ->where(fn ($match) => $match->whereColumn('a.normalized_phone', 'contact_histories.normalized_phone')
                    ->when($includeOriginalContactEvidence, fn ($evidence) => $evidence->orWhereColumn('a.original_contact_id', 'contact_histories.contact_id')))
                ->where('a.is_contacted', true), 'phone_contacted')
            ->selectSub(fn ($q) => $q->from('marketing_activities as a')->selectRaw('COUNT(*)')
                ->whereColumn('a.team_id', 'contact_histories.team_id')->whereColumn('a.normalized_phone', 'contact_histories.normalized_phone')->where('a.review_required', true), 'legacy_review');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(MarketingActivity::class, 'original_contact_id', 'contact_id');
    }
}
