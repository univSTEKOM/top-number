<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\ContactCopyAttempt;
use App\Models\ContactCopyBatch;
use App\Models\MarketingActivity;
use App\Models\Team;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ContactCopyService
{
    public function prepare(User $user, string $requestId, array $ids): ContactCopyBatch
    {
        sort($ids, SORT_NUMERIC);

        return DB::transaction(function () use ($user, $requestId, $ids) {
            $actor = $this->lockActor($user);
            // Serialize stock reservations and transfers within the owning team.
            Team::whereKey($actor->stockTeamId())->lockForUpdate()->firstOrFail();
            $existing = ContactCopyBatch::whereKey($requestId)->lockForUpdate()->first();
            if ($existing) {
                $this->authorizeBatch($actor, $existing);
                $existingIds = $existing->items()->orderBy('original_contact_id')->pluck('original_contact_id')->map(fn ($id) => (int) $id)->all();
                abort_unless($existingIds === $ids, 409, 'Payload permintaan copy tidak sesuai.');

                $existing->update(['last_retry_at' => now()]);
                app(CopyAuditService::class)->record($actor, 'prepare_replayed', $existing);

                return $existing->load('items');
            }

            abort_if(ContactCopyBatch::where('user_id', $actor->id)->unresolved()->exists(), 409, 'Selesaikan batch yang masih tertahan sebelum membuat payload baru.');

            $contacts = Contact::query()->activeTeamStock($actor)->whereIn('contacts.id', $ids)
                ->orderBy('contacts.id')->lockForUpdate()->get();
            abort_unless($contacts->count() === count($ids), 404);
            abort_unless($contacts->every(fn ($contact) => $contact->isCanonicalPhone()), 422, 'Ada nomor lama yang belum valid. Hubungi superadmin untuk verifikasi.');

            $available = Contact::query()->whereIn('contacts.id', $ids)->availableForCopy()->count();
            abort_unless($available === count($ids), 409, 'Sebagian nomor sudah dihubungi atau sedang dicopy. Muat ulang daftar.');
            abort_unless($contacts->pluck('normalized_phone')->unique()->count() === $contacts->count(), 409, 'Pilih satu baris saja untuk setiap nomor telepon.');

            $batch = ContactCopyBatch::create([
                'id' => $requestId,
                'user_id' => $actor->id,
                'actor_id' => $actor->id,
                'team_id' => $actor->stockTeamId(),
                'actor_name' => $actor->name,
                'marketing_channel' => $actor->marketing_channel ?? User::MARKETING_CHANNEL_TOPLOKER,
                'status' => app(CopyAuditService::class)->recentCancellations($actor->id) >= config('contact_copy.cancellations_before_review') ? 'review' : 'prepared',
            ]);
            foreach ($contacts as $contact) {
                DB::table('team_contact_claims')->insert([
                    'team_id' => $batch->team_id,
                    'normalized_phone' => $contact->normalized_phone,
                    'batch_id' => $batch->id,
                ]);
                $batch->items()->create([
                    'original_contact_id' => $contact->id,
                    'contact_name' => $contact->contact_name,
                    'city' => $contact->city,
                    'phone' => $contact->phone,
                    'normalized_phone' => $contact->normalized_phone,
                ]);
            }
            Contact::whereIn('id', $ids)->update(['pending_copy_batch_id' => $batch->id]);

            if ($batch->status === 'review') {
                $batch->update(['needs_review' => true, 'review_reason' => 'Pola prepare/cancel berulang memerlukan tinjauan.']);
            }
            app(CopyAuditService::class)->record($actor, 'prepared', $batch, $batch->review_reason, ['item_count' => count($ids)]);

            return $batch->load('items');
        }, 3);
    }

    public function complete(User $user, string $batchId, string $copiedAt, ?string $attemptId = null, ?array $timing = null): ContactCopyBatch
    {
        return DB::transaction(function () use ($user, $batchId, $copiedAt, $attemptId, $timing) {
            $actor = $this->lockActor($user);
            Team::whereKey($actor->stockTeamId())->lockForUpdate()->firstOrFail();
            $batch = ContactCopyBatch::whereKey($batchId)->lockForUpdate()->firstOrFail();
            $this->authorizeBatch($actor, $batch);
            if ($batch->status === 'completed') {
                $reported = $batch->events()->where('event', 'copy_confirmed')->value('metadata');
                $reported = is_string($reported) ? json_decode($reported, true) : $reported;
                $originalTime = Carbon::parse($reported['reported_time'] ?? $batch->copied_at);
                abort_unless($batch->completed_attempt_id === $attemptId
                    && Carbon::parse($copiedAt)->equalTo($originalTime), 409, 'Retry harus memakai percobaan dan waktu sukses yang sama.');
                $batch->update(['last_retry_at' => now()]);
                app(CopyAuditService::class)->record($actor, 'complete_replayed', $batch, attemptId: $attemptId);

                return $batch->load('items');
            }
            abort_unless($batch->status === 'prepared', 409, 'Reservasi copy telah dibatalkan.');

            $attempt = $attemptId ? ContactCopyAttempt::whereKey($attemptId)->where('batch_id', $batch->id)->lockForUpdate()->first() : null;
            abort_unless($attempt && in_array($attempt->status, ['started', 'unknown'], true), 409, 'Konfirmasi memerlukan percobaan clipboard yang sah.');
            $time = Carbon::parse($copiedAt)->setTimezone(config('app.timezone'));
            abort_unless($time->greaterThanOrEqualTo($attempt->started_at->copy()->subSeconds(5)) && $time->lessThanOrEqualTo(now()->addSeconds(5)), 422, 'Waktu copy tidak valid.');

            $items = $batch->items()->orderBy('original_contact_id')->get();
            // A prepared batch remains recoverable across month boundaries. Archiving skips it.
            $contacts = Contact::where('team_id', $batch->team_id)
                ->whereIn('id', $items->pluck('original_contact_id'))
                ->where('pending_copy_batch_id', $batch->id)->orderBy('id')->lockForUpdate()->get();
            abort_unless($contacts->count() === $items->count(), 409, 'Reservasi berubah. Hubungi superadmin; jangan copy ulang.');

            foreach ($items as $item) {
                MarketingActivity::create([
                    'activity_key' => 'copy:'.$item->original_contact_id,
                    'source' => 'clipboard_copy',
                    'original_contact_id' => $item->original_contact_id,
                    'team_id' => $batch->team_id,
                    'user_id' => $batch->user_id,
                    'actor_id' => $batch->actor_id,
                    'actor_name' => $batch->actor_name,
                    'marketing_channel' => $batch->marketing_channel,
                    'batch_id' => $batch->id,
                    'contact_name' => $item->contact_name,
                    'phone' => $item->phone,
                    'normalized_phone' => $item->normalized_phone,
                    'is_contacted' => true,
                    'occurred_at' => $time,
                ]);
            }
            Contact::whereIn('id', $contacts->modelKeys())->update([
                'is_contacted' => true,
                'status' => Contact::STATUS_CONTACTED,
                'status_updated_by' => $actor->id,
                'status_updated_at' => $time,
                'contacted_at' => $time,
                'contacted_by_leader_id' => $actor->id,
                'pending_copy_batch_id' => null,
            ]);
            $batch->update(['status' => 'completed', 'copied_at' => $time, 'completed_attempt_id' => $attempt->id, 'needs_review' => false]);
            $attempt->update(['status' => 'copied', 'finished_at' => now()]);
            $uncertainty = $timing['uncertainty_ms'] ?? null;
            $boundary = $uncertainty !== null && $time->copy()->subMilliseconds($uncertainty)->toDateString() !== $time->copy()->addMilliseconds($uncertainty)->toDateString();
            if ($boundary) {
                $batch->update(['needs_review' => true, 'review_reason' => 'Rentang estimasi waktu clipboard melintasi tanggal; tinjau metadata waktu, jangan ubah bukti otomatis.']);
            }
            app(CopyAuditService::class)->record($actor, 'copy_confirmed', $batch, metadata: [
                'confirmation' => 'browser_report', 'reported_time' => $copiedAt,
                'time_estimate' => $timing ?? ['method' => 'legacy_client_estimate'],
                'date_boundary_uncertain' => $boundary, 'activity_timezone' => config('app.timezone'),
            ], attemptId: $attempt->id, from: 'prepared');
            DB::table('team_contact_claims')->where('batch_id', $batch->id)->update(['completed_at' => $time]);

            return $batch->load('items');
        }, 3);
    }

    public function startAttempt(User $user, string $batchId, string $attemptId, bool $recovery = false): array
    {
        return DB::transaction(function () use ($user, $batchId, $attemptId, $recovery) {
            $actor = $this->lockActor($user);
            Team::whereKey($actor->stockTeamId())->lockForUpdate()->firstOrFail();
            $batch = ContactCopyBatch::whereKey($batchId)->lockForUpdate()->firstOrFail();
            $this->authorizeBatch($actor, $batch);
            abort_unless($batch->status === 'prepared', 409, 'Batch tidak tersedia untuk percobaan clipboard.');
            $existing = ContactCopyAttempt::whereKey($attemptId)->lockForUpdate()->first();
            if ($existing) {
                abort_unless($existing->batch_id === $batch->id, 404);
                if ($existing->status === 'started') {
                    $existing->update(['status' => 'unknown']);
                    $batch->update(['clipboard_uncertain' => true, 'needs_review' => true, 'review_reason' => 'Respons awal percobaan tidak pasti.']);
                }
                $batch->update(['last_retry_at' => now()]);
                app(CopyAuditService::class)->record($actor, 'attempt_replayed', $batch, attemptId: $attemptId);

                return ['batch' => $batch->load('items'), 'attempt' => $existing, 'can_write' => false];
            }
            $previousOpen = $batch->attempts()->where('status', 'started')->exists();
            if ($previousOpen) {
                $batch->attempts()->where('status', 'started')->update(['status' => 'unknown']);
            }
            $uncertain = $batch->clipboard_uncertain || $recovery || $previousOpen;
            $attempt = ContactCopyAttempt::create(['id' => $attemptId, 'batch_id' => $batch->id, 'status' => 'started', 'started_at' => now()]);
            $batch->update([
                'clipboard_uncertain' => $uncertain,
                'needs_review' => $batch->needs_review || $uncertain,
                'review_reason' => $uncertain ? 'Hasil percobaan clipboard sebelumnya belum pasti.' : $batch->review_reason,
                'last_attempt_at' => now(), 'last_retry_at' => $batch->attempt_count || $recovery ? now() : $batch->last_retry_at,
                'attempt_count' => $batch->attempt_count + 1,
            ]);
            app(CopyAuditService::class)->record($actor, 'attempt_started', $batch, metadata: ['recovery' => $recovery, 'uncertain' => $uncertain], attemptId: $attemptId);

            return ['batch' => $batch->load('items'), 'attempt' => $attempt, 'can_write' => true];
        }, 3);
    }

    public function failAttempt(User $user, string $batchId, string $attemptId, string $reason): ContactCopyBatch
    {
        return DB::transaction(function () use ($user, $batchId, $attemptId, $reason) {
            $actor = $this->lockActor($user);
            Team::whereKey($actor->stockTeamId())->lockForUpdate()->firstOrFail();
            $batch = ContactCopyBatch::whereKey($batchId)->lockForUpdate()->firstOrFail();
            $this->authorizeBatch($actor, $batch);
            $attempt = ContactCopyAttempt::whereKey($attemptId)->where('batch_id', $batchId)->lockForUpdate()->firstOrFail();
            if ($batch->status === 'cancelled' && $attempt->status === 'failed') {
                app(CopyAuditService::class)->record($actor, 'failure_replayed', $batch, attemptId: $attemptId);

                return $batch->load('items');
            }
            abort_unless($batch->status === 'prepared', 409, 'Batch tidak dapat dilaporkan gagal.');
            abort_if($attempt->status === 'copied', 409, 'Keberhasilan copy tidak dapat dibatalkan.');
            if ($attempt->status !== 'unknown') {
                $attempt->update(['status' => 'failed', 'finished_at' => now(), 'failure_reason' => $reason]);
            }
            app(CopyAuditService::class)->record($actor, 'clipboard_failed', $batch, $reason, ['evidence' => 'browser_report'], $attemptId);
            if (! $batch->clipboard_uncertain && ! $batch->attempts()->where('status', '!=', 'failed')->exists()) {
                return $this->releaseOrReview($actor, $batch, 'Browser melaporkan kegagalan clipboard: '.$reason);
            }
            $batch->update(['clipboard_uncertain' => true, 'needs_review' => true, 'review_reason' => 'Retry gagal; hasil clipboard sebelumnya tetap tidak pasti.']);
            app(CopyAuditService::class)->record($actor, 'uncertain_reservation_held', $batch, $batch->review_reason, attemptId: $attemptId);

            return $batch->load('items');
        }, 3);
    }

    public function cancel(User $user, string $batchId, string $reason = 'Pembatalan sebelum clipboard dimulai.'): ContactCopyBatch
    {
        return DB::transaction(function () use ($user, $batchId, $reason) {
            $actor = $this->lockActor($user);
            Team::whereKey($actor->stockTeamId())->lockForUpdate()->firstOrFail();
            $batch = ContactCopyBatch::whereKey($batchId)->lockForUpdate()->firstOrFail();
            $this->authorizeBatch($actor, $batch);
            if ($batch->status === 'cancelled') {
                app(CopyAuditService::class)->record($actor, 'cancel_replayed', $batch, $reason);

                return $batch->load('items');
            }
            abort_unless($batch->status === 'prepared' && ! $batch->clipboard_uncertain
                && ! $batch->attempts()->where('status', '!=', 'failed')->exists(), 409, 'Hasil clipboard mungkin sudah berhasil. Reservasi tidak boleh dilepas melalui cancel.');

            return $this->releaseOrReview($actor, $batch, $reason);
        }, 3);
    }

    private function releaseOrReview(User $actor, ContactCopyBatch $batch, string $reason): ContactCopyBatch
    {
        if (app(CopyAuditService::class)->recentCancellations($actor->id) >= config('contact_copy.cancellations_before_review') - 1) {
            $batch->update(['status' => 'review', 'needs_review' => true, 'review_reason' => 'Pola pembatalan berulang; perlu tinjauan administrator.']);
            app(CopyAuditService::class)->record($actor, 'cancel_review_required', $batch, $reason, from: 'prepared');

            return $batch->load('items');
        }
        Contact::where('pending_copy_batch_id', $batch->id)->update(['pending_copy_batch_id' => null]);
        DB::table('team_contact_claims')->where('batch_id', $batch->id)->whereNull('completed_at')->delete();
        $batch->update(['status' => 'cancelled']);
        app(CopyAuditService::class)->record($actor, 'cancelled', $batch, $reason, from: 'prepared');

        return $batch->load('items');
    }

    public function authorizeBatch(User $user, ContactCopyBatch $batch): void
    {
        abort_unless($user->isLeader() && $user->stockTeamId()
            && (int) $batch->user_id === (int) $user->id
            && (int) $batch->team_id === $user->stockTeamId()
            && $batch->marketing_channel === ($user->marketing_channel ?? User::MARKETING_CHANNEL_TOPLOKER), 404);
    }

    private function lockActor(User $user): User
    {
        if (DB::getDriverName() === 'sqlite') {
            // SQLite has no SELECT FOR UPDATE. Obtain its writer lock before
            // reading stock so two DEFERRED transactions cannot share a stale snapshot.
            DB::table('users')->where('id', $user->id)->update(['id' => DB::raw('id')]);
        }
        $actor = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
        abort_unless($actor->isLeader() && $actor->hasValidMarketingAssignment(), 403, 'Marketing Utama harus memiliki tim dan channel yang valid.');

        return $actor;
    }
}
