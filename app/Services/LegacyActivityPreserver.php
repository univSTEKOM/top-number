<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class LegacyActivityPreserver
{
    /** Copy evidence without changing ownership, status, attribution, or duplicate rules. */
    public function preserve(?array $contactIds = null): void
    {
        $users = DB::table('users')->get(['id', 'name'])->keyBy('id');
        DB::table('contact_channel_histories as h')->join('contacts as c', 'c.id', '=', 'h.contact_id')
            ->when($contactIds !== null, fn ($q) => $q->whereIn('c.id', $contactIds))
            ->select('h.*', 'c.team_id', 'c.contact_name', 'c.phone', 'c.normalized_phone', 'c.is_contacted as legacy_contact_is_contacted')
            ->orderBy('h.id')->chunkById(500, function ($rows) use ($users): void {
                foreach ($rows as $row) {
                    $this->insert('legacy:channel:'.$row->id, $row->contact_id, $row->team_id,
                        $row->marketing_user_id, $users, $row->marketing_channel, $row->contact_name,
                        $row->phone, $row->normalized_phone, $row->is_contacted,
                        $row->contacted_at ?? $row->status_updated_at, (array) $row,
                        (bool) $row->is_contacted !== (bool) $row->legacy_contact_is_contacted);
                }
            }, 'h.id', 'id');

        foreach (['contacts', 'contact_histories'] as $table) {
            DB::table($table)->where(fn ($q) => $q->where('is_contacted', true)->orWhere('status', 'sudah_dihubungi')->orWhereNotNull('contacted_at')->orWhereNotNull('contacted_by_leader_id'))
                ->when($contactIds !== null, fn ($q) => $q->whereIn($table === 'contacts' ? 'id' : 'contact_id', $contactIds))
                ->orderBy('id')->chunkById(500, function ($rows) use ($table, $users): void {
                    foreach ($rows as $row) {
                        $originalId = $table === 'contacts' ? $row->id : $row->contact_id;
                        if ($originalId && DB::table('marketing_activities')->where('original_contact_id', $originalId)
                            ->where(fn ($q) => $q->whereIn('source', ['clipboard_copy', 'administrative_hold'])->orWhere(fn ($q) => $q
                                ->where('marketing_channel', User::MARKETING_CHANNEL_TOPLOKER)->where('is_contacted', true)))->exists()) {
                            continue;
                        }
                        $key = $originalId ? 'legacy:contact:'.$originalId : 'legacy:archive:'.$row->id;
                        $this->insert($key, $originalId, $row->team_id,
                            $row->contacted_by_leader_id ?? $row->status_updated_by, $users,
                            User::MARKETING_CHANNEL_TOPLOKER, $row->contact_name, $row->phone,
                            $row->normalized_phone, $row->is_contacted, $row->contacted_at ?? $row->status_updated_at, (array) $row,
                            ($row->status === 'sudah_dihubungi') !== (bool) $row->is_contacted
                                || (! $row->is_contacted && ($row->contacted_at !== null || $row->contacted_by_leader_id !== null)));
                    }
                });
        }
    }

    private function insert(string $key, ?int $contactId, ?int $teamId, ?int $userId, $users, string $channel, ?string $name, string $phone, ?string $normalized, bool|int $contacted, ?string $time, array $evidence, bool $review = false): void
    {
        // A unique key makes repeated preservation and archive runs safe.
        if (DB::table('marketing_activities')->where('activity_key', $key)->exists()) {
            return;
        }
        DB::table('marketing_activities')->insert([
            'activity_key' => $key,
            'source' => 'legacy_status',
            'original_contact_id' => $contactId,
            'team_id' => $teamId,
            'user_id' => $userId && $users->has($userId) ? $userId : null,
            'actor_id' => $userId,
            'actor_name' => $userId ? ($users->get($userId)?->name ?? 'User lama #'.$userId) : null,
            'marketing_channel' => $channel,
            'contact_name' => $name,
            'phone' => $phone,
            'normalized_phone' => $normalized,
            'is_contacted' => (bool) $contacted,
            'review_required' => $review,
            'occurred_at' => $time,
            'legacy_evidence' => json_encode($evidence, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
