<?php

namespace App\Models;

use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

#[Fillable([
    'contact_name',
    'city',
    'phone',
    'normalized_phone',
    'period_key',
    'dedup_week',
    'team_id',
    'marketing_channel',
    'sub_leader_id',
    'input_by',
    'leader_id',
    'status',
    'is_contacted',
    'status_updated_by',
    'status_updated_at',
    'contacted_at',
    'contacted_by_leader_id',
])]
class Contact extends Model
{
    public const STATUS_UNCONTACTED = 'belum_dihubungi';

    public const STATUS_CONTACTED = 'sudah_dihubungi';

    public static function activePeriodKey(): string
    {
        return now()->format('Y-m');
    }

    public function scopeActiveToplokerTeam(Builder $query, User $user): Builder
    {
        return $query->activeTeamStock($user);
    }

    public function scopeActiveTeamStock(Builder $query, User $user): Builder
    {
        return $query->where('contacts.period_key', self::activePeriodKey())
            ->when(
                $user->isLeader() && $user->hasValidMarketingAssignment(),
                fn (Builder $query) => $query->where('contacts.team_id', $user->stockTeamId()),
                fn (Builder $query) => $query->whereRaw('1 = 0')
            );
    }

    public function scopeSharedContacted(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('contacts.is_contacted', true)
            ->orWhereHas('contactChannelHistories', fn (Builder $history) => $history->where('is_contacted', true))
            ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('marketing_activities as a')
                ->whereColumn('a.team_id', 'contacts.team_id')->whereColumn('a.normalized_phone', 'contacts.normalized_phone')->where('a.is_contacted', true)));
    }

    public function scopeSharedUncontacted(Builder $query): Builder
    {
        return $query->where('contacts.is_contacted', false)
            ->where('contacts.status', self::STATUS_UNCONTACTED)->whereNull('contacts.contacted_at')->whereNull('contacts.contacted_by_leader_id')
            ->whereDoesntHave('contactChannelHistories', fn (Builder $history) => $history->where('is_contacted', true))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('marketing_activities as a')
                ->whereColumn('a.team_id', 'contacts.team_id')->whereColumn('a.normalized_phone', 'contacts.normalized_phone')
                ->where(fn ($q) => $q->where('a.is_contacted', true)->orWhere('a.review_required', true)));
    }

    public function scopeAvailableForCopy(Builder $query): Builder
    {
        return $query->sharedUncontacted()->whereNull('contacts.pending_copy_batch_id')->whereNotNull('contacts.normalized_phone')
            ->whereColumn('contacts.phone', 'contacts.normalized_phone')
            ->whereRaw('LENGTH(contacts.phone) = LENGTH(contacts.normalized_phone)')
            ->where('contacts.normalized_phone', 'like', '62%')->whereRaw('LENGTH(contacts.normalized_phone) BETWEEN 10 AND 15')
            ->whereRaw(DB::getDriverName() === 'sqlite' ? "contacts.normalized_phone NOT GLOB '*[^0-9]*'" : "contacts.normalized_phone NOT REGEXP '[^0-9]'")
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('team_contact_claims as claims')
                ->whereColumn('claims.team_id', 'contacts.team_id')->whereColumn('claims.normalized_phone', 'contacts.normalized_phone'));
    }

    public function scopeWithSharedStatus(Builder $query): Builder
    {
        return $query->select('contacts.*')
            ->selectSub(fn ($q) => $q->from('marketing_activities as a')->selectRaw('COUNT(*)')
                ->whereColumn('a.original_contact_id', 'contacts.id')->where('a.source', 'clipboard_copy'), 'verified_copies')
            ->selectSub(fn ($q) => $q->from('marketing_activities as a')->selectRaw('COUNT(*)')
                ->whereColumn('a.team_id', 'contacts.team_id')->whereColumn('a.normalized_phone', 'contacts.normalized_phone')->where('a.review_required', true), 'legacy_review')
            ->selectSub(fn ($q) => $q->from('marketing_activities as a')->selectRaw('COUNT(*)')
                ->whereColumn('a.team_id', 'contacts.team_id')->whereColumn('a.normalized_phone', 'contacts.normalized_phone')->where('a.is_contacted', true), 'phone_contacted')
            ->selectSub(fn ($q) => $q->from('team_contact_claims as claims')->selectRaw('COUNT(*)')
                ->whereColumn('claims.team_id', 'contacts.team_id')->whereColumn('claims.normalized_phone', 'contacts.normalized_phone'), 'phone_claimed')
            ->selectSub(fn ($q) => $q->from('team_contact_claims as claims')->selectRaw('COUNT(*)')
                ->whereColumn('claims.team_id', 'contacts.team_id')->whereColumn('claims.normalized_phone', 'contacts.normalized_phone')->whereNull('completed_at'), 'phone_reserved');
    }

    public function scopeReservedForCopy(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNotNull('contacts.pending_copy_batch_id')
            ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('team_contact_claims as claims')
                ->whereColumn('claims.team_id', 'contacts.team_id')->whereColumn('claims.normalized_phone', 'contacts.normalized_phone')
                ->whereNull('claims.completed_at')));
    }

    /**
     * Legacy ISO week metadata retained for compatibility. Duplicate validation
     * uses contact_phone_reservations and does not depend on this value.
     */
    public static function activeDedupWeekKey(): string
    {
        return now()->format('o-\WW');
    }

    /** Phones remain reserved across teams, channels, deletion and archival. */
    public function scopeRecentlyRegistered(Builder $query): Builder
    {
        return $query->whereIn('normalized_phone', static::recentPhoneReservations());
    }

    public static function recentPhoneReservations()
    {
        return DB::table('contact_phone_reservations')
            ->select('normalized_phone')->where('registered_at', '>=', now()->startOfDay()->subDays(6));
    }

    public static function isRollingDuplicate(QueryException $exception): bool
    {
        return str_contains($exception->getMessage(), 'contact_phone_rolling_duplicate');
    }

    /** Insert independently so a concurrent duplicate does not discard valid rows. */
    public static function bulkInsertIgnoringDuplicates(array $rows, int $chunkSize = 500): int
    {
        $inserted = 0;
        foreach ($rows as $row) {
            try {
                static::query()->insert($row + ['created_at' => now(), 'updated_at' => now()]);
                $inserted++;
            } catch (QueryException $exception) {
                if (! static::isRollingDuplicate($exception)) {
                    throw $exception;
                }
            }
        }

        return $inserted;
    }

    public static function statusFromInput(string $value): string
    {
        return $value === 'contacted'
            ? self::STATUS_CONTACTED
            : self::STATUS_UNCONTACTED;
    }

    public function isContacted(): bool
    {
        if ($this->phone_contacted) {
            return true;
        }
        if (array_key_exists('channel_contacted', $this->attributes)) {
            return (bool) $this->is_contacted || (bool) $this->channel_contacted;
        }
        if ($this->relationLoaded('contactChannelHistories')) {
            return (bool) $this->is_contacted || $this->contactChannelHistories->contains('is_contacted', true);
        }
        if (array_key_exists('is_contacted', $this->attributes)) {
            return (bool) $this->is_contacted;
        }

        return $this->status === self::STATUS_CONTACTED;
    }

    public function statusLabel(): string
    {
        if ($this->requiresLegacyReview()) {
            return 'Perlu tinjauan status lama (terkunci)';
        }

        return $this->isContacted() ? 'Sudah Dihubungi' : 'Belum Dihubungi';
    }

    public function isCanonicalPhone(): bool
    {
        return PhoneNumber::isValid((string) $this->normalized_phone)
            && PhoneNumber::normalize((string) $this->normalized_phone) === $this->normalized_phone
            && $this->phone === $this->normalized_phone;
    }

    public function isReservedForCopy(): bool
    {
        return (bool) $this->pending_copy_batch_id || (bool) $this->phone_reserved;
    }

    /** The stock list and CSV use the same status precedence. */
    public function stockStatusLabel(): string
    {
        if (! $this->isCanonicalPhone()) {
            return 'Perlu verifikasi nomor lama';
        }
        if ($this->requiresLegacyReview()) {
            return 'Perlu tinjauan status lama (terkunci)';
        }
        if ($this->isReservedForCopy()) {
            return 'Sedang dicopy';
        }
        if ($this->phone_claimed && ! $this->isContacted()) {
            return 'Nomor telah diklaim (terkunci)';
        }

        return $this->statusLabel();
    }

    public function requiresLegacyReview(): bool
    {
        if ($this->verified_copies) {
            return false;
        }

        return (bool) $this->legacy_review
            || ($this->status === self::STATUS_CONTACTED) !== (bool) $this->is_contacted
            || (! $this->is_contacted && ($this->contacted_at !== null || $this->contacted_by_leader_id !== null))
            || ($this->relationLoaded('contactChannelHistories') && $this->contactChannelHistories->contains(fn ($h) => (bool) $h->is_contacted !== (bool) $this->is_contacted));
    }

    protected function casts(): array
    {
        return [
            'contacted_at' => 'datetime',
            'status_updated_at' => 'datetime',
            'is_contacted' => 'boolean',
        ];
    }

    public function getWhatsappPhoneAttribute(): string
    {
        if ($this->normalized_phone) {
            return $this->normalized_phone;
        }

        $phone = preg_replace('/\D+/', '', (string) $this->phone) ?? '';

        if (str_starts_with($phone, '0')) {
            return '62'.substr($phone, 1);
        }

        return $phone;
    }

    public function getWhatsappUrlAttribute(): string
    {
        return 'https://wa.me/'.$this->whatsapp_phone;
    }

    public function statusUpdatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_updated_by');
    }

    public function inputBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'input_by');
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
        return $this->belongsTo(Team::class);
    }

    public function pendingCopyBatch(): BelongsTo
    {
        return $this->belongsTo(ContactCopyBatch::class, 'pending_copy_batch_id');
    }

    /**
     * All channel history records for this contact.
     */
    public function contactChannelHistories(): HasMany
    {
        return $this->hasMany(ContactChannelHistory::class);
    }
}
