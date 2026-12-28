<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

#[Fillable(['name', 'email', 'password', 'role', 'leader_id', 'team_id', 'marketing_channel', 'is_active', 'last_activity_at'])]
#[Hidden(['password', 'remember_token'])]
/**
 * @mixin Builder
 */
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_OWNER = 'owner';

    public const ROLE_SUPERADMIN = 'superadmin';

    public const ROLE_LEADER = 'leader';

    public const ROLE_SUB_LEADER = 'sub_leader';

    // Marketing channels
    public const MARKETING_CHANNEL_TOPLOKER = 'toploker';

    public const MARKETING_CHANNEL_TOPMATCH = 'topmatch';

    public const MARKETING_CHANNEL_KERJA_MALAM = 'kerja_malam';

    // Daily targets per role/channel
    public const TARGET_LEADER = 300;

    public const TARGET_SUB_LEADER = 150;

    public const TARGET_TOPMATCH = 200;

    public const TARGET_KERJA_MALAM = 200;

    /**
     * Returns all valid system roles.
     *
     * @return array<string>
     */
    public static function allRoles(): array
    {
        return [
            self::ROLE_OWNER,
            self::ROLE_SUPERADMIN,
            self::ROLE_LEADER,
            self::ROLE_SUB_LEADER,
        ];
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            self::ROLE_OWNER => 'Owner',
            self::ROLE_SUPERADMIN => 'Superadmin',
            self::ROLE_LEADER => 'Marketing Utama',
            self::ROLE_SUB_LEADER => 'Asisten Marketing',
            default => (string) $this->role,
        };
    }

    /**
     * Returns all valid marketing channel values.
     *
     * @return array<string>
     */
    public static function allMarketingChannels(): array
    {
        return [
            self::MARKETING_CHANNEL_TOPLOKER,
            self::MARKETING_CHANNEL_TOPMATCH,
            self::MARKETING_CHANNEL_KERJA_MALAM,
        ];
    }

    /** Legacy null is explicitly Toploker; other unknown values never inherit it. */
    public function effectiveMarketingChannel(): string
    {
        return $this->marketing_channel ?? self::MARKETING_CHANNEL_TOPLOKER;
    }

    public function hasValidMarketingAssignment(): bool
    {
        if ($this->isLeader()) {
            return in_array($this->effectiveMarketingChannel(), self::allMarketingChannels(), true)
                && $this->stockTeamId() !== null && Team::whereKey($this->stockTeamId())->exists();
        }
        if ($this->isSubLeader()) {
            $ids = $this->inputTeamIds();

            return in_array($this->effectiveMarketingChannel(), [self::MARKETING_CHANNEL_TOPLOKER, self::MARKETING_CHANNEL_TOPMATCH], true)
                && count($ids) > 0 && Team::whereIn('id', $ids)->count() === count($ids);
        }

        return false;
    }

    /**
     * Human-readable label for this user's marketing channel.
     */
    public function marketingChannelLabel(): string
    {
        return self::channelLabel($this->marketing_channel);
    }

    public static function channelLabel(?string $channel): string
    {
        return match ($channel) {
            self::MARKETING_CHANNEL_TOPMATCH => 'Topmatch',
            self::MARKETING_CHANNEL_KERJA_MALAM => 'Kerja Malam',
            default => 'Toploker',
        };
    }

    /**
     * Daily target for this leader based on their marketing channel.
     */
    public function getDailyTarget(): int
    {
        return self::dailyTargetForChannel($this->marketing_channel);
    }

    public static function dailyTargetForChannel(?string $channel): int
    {
        return match ($channel) {
            self::MARKETING_CHANNEL_TOPMATCH => self::TARGET_TOPMATCH,
            self::MARKETING_CHANNEL_KERJA_MALAM => self::TARGET_KERJA_MALAM,
            default => self::TARGET_LEADER,
        };
    }

    public function isToploker(): bool
    {
        $channel = $this->marketing_channel ?? self::MARKETING_CHANNEL_TOPLOKER;

        return $channel === self::MARKETING_CHANNEL_TOPLOKER;
    }

    public function isTopmatch(): bool
    {
        return $this->marketing_channel === self::MARKETING_CHANNEL_TOPMATCH;
    }

    public function isKerjaMalam(): bool
    {
        return $this->marketing_channel === self::MARKETING_CHANNEL_KERJA_MALAM;
    }

    /**
     * Presentation helper only; stock authorization is always team-based.
     */
    public function isSpecialChannel(): bool
    {
        return $this->isTopmatch() || $this->isKerjaMalam();
    }

    /** Leaders have one stock-owning team; team_user describes assistant input assignments. */
    public function stockTeamId(): ?int
    {
        return $this->isLeader() && $this->team_id ? (int) $this->team_id : null;
    }

    public function inputTeamIds(): array
    {
        $ids = DB::table('team_user')->where('user_id', $this->id)->orderBy('team_id')->pluck('team_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        // Preserve explicitly assigned primary teams on older assistant accounts.
        return $ids ?: ($this->team_id ? [(int) $this->team_id] : []);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_activity_at' => 'datetime',
        ];
    }

    public function leader(): BelongsTo
    {
        return $this->belongsTo(self::class, 'leader_id');
    }

    public function subLeaders(): HasMany
    {
        return $this->hasMany(self::class, 'leader_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_id');
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'team_user')->withTimestamps();
    }

    public function contactsEntered(): HasMany
    {
        return $this->hasMany(Contact::class, 'sub_leader_id');
    }

    public function contactsAsLeader(): HasMany
    {
        return $this->hasMany(Contact::class, 'leader_id');
    }

    public function contactsHandled(): HasMany
    {
        return $this->hasMany(Contact::class, 'contacted_by_leader_id');
    }

    public function channelHistories(): HasMany
    {
        return $this->hasMany(ContactChannelHistory::class, 'marketing_user_id');
    }

    public function isOwner(): bool
    {
        return $this->role === self::ROLE_OWNER;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPERADMIN;
    }

    public function isLeader(): bool
    {
        return $this->role === self::ROLE_LEADER;
    }

    public function isSubLeader(): bool
    {
        return $this->role === self::ROLE_SUB_LEADER;
    }

    public function isActive(): bool
    {
        return $this->is_active ?? true;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->isActive()) {
            return false;
        }

        return match ($panel->getId()) {
            'owner' => $this->isOwner(),
            'admin' => $this->isSuperAdmin(),
            'leader' => $this->isLeader() && $this->hasValidMarketingAssignment(),
            'asisten-marketing' => $this->isSubLeader() && $this->hasValidMarketingAssignment(),
            default => false,
        };
    }
}
