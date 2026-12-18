<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\ContactCopyBatch;
use App\Models\MarketingActivity;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CopyReservationReviewService
{
    public function resolve(User $admin, string $batchId, string $action, string $reason): ContactCopyBatch
    {
        return DB::transaction(function () use ($admin, $batchId, $action, $reason) {
            abort_unless(User::whereKey($admin->id)->where('role', User::ROLE_SUPERADMIN)->exists(), 403);
            $ownerId = ContactCopyBatch::whereKey($batchId)->value('user_id');
            if ($ownerId) {
                User::whereKey($ownerId)->lockForUpdate()->first();
            }
            $teamId = ContactCopyBatch::whereKey($batchId)->value('team_id');
            Team::whereKey($teamId)->lockForUpdate()->first();
            $batch = ContactCopyBatch::whereKey($batchId)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($batch->status, ['prepared', 'review'], true), 409, 'Batch sudah diselesaikan; bukti tidak boleh diubah.');
            $from = $batch->status;
            if ($action === 'hold') {
                $batch->update(['status' => 'review', 'needs_review' => true, 'review_reason' => $reason]);
            } elseif ($action === 'resume') {
                abort_unless($batch->status === 'review', 409);
                $batch->update(['status' => 'prepared', 'review_reason' => $reason]);
            } elseif ($action === 'cancel') {
                abort_if($batch->clipboard_uncertain || $batch->attempts()->where('status', '!=', 'failed')->exists(), 409, 'Hasil clipboard tidak pasti. Jangan lepaskan nomor; gunakan penahanan atau penutupan konservatif.');
                Contact::where('pending_copy_batch_id', $batch->id)->update(['pending_copy_batch_id' => null]);
                DB::table('team_contact_claims')->where('batch_id', $batch->id)->whereNull('completed_at')->delete();
                $batch->update(['status' => 'cancelled', 'needs_review' => false, 'review_reason' => $reason]);
            } elseif ($action === 'consume') {
                $items = $batch->items()->orderBy('original_contact_id')->get();
                $contacts = Contact::whereIn('id', $items->pluck('original_contact_id'))->where('team_id', $batch->team_id)
                    ->where('pending_copy_batch_id', $batch->id)->orderBy('id')->lockForUpdate()->get();
                abort_unless($contacts->count() === $items->count()
                    && DB::table('team_contact_claims')->where('batch_id', $batch->id)->whereNull('completed_at')->count() === $items->count(), 409, 'Integritas reservasi perlu diperiksa. Tidak ada stok yang dilepas.');
                foreach ($items as $item) {
                    MarketingActivity::create([
                        'activity_key' => 'admin-hold:'.$item->original_contact_id,
                        'source' => 'administrative_hold', 'original_contact_id' => $item->original_contact_id,
                        'team_id' => $batch->team_id, 'user_id' => $admin->id, 'actor_id' => $admin->id,
                        'actor_name' => $admin->name, 'marketing_channel' => $batch->marketing_channel,
                        'batch_id' => $batch->id, 'contact_name' => $item->contact_name,
                        'phone' => $item->phone, 'normalized_phone' => $item->normalized_phone,
                        'is_contacted' => true, 'occurred_at' => now(),
                        'legacy_evidence' => ['resolution' => 'conservative_hold', 'reason' => $reason, 'original_actor_id' => $batch->actor_id, 'clipboard_success_verified' => false],
                    ]);
                }
                Contact::whereIn('id', $contacts->modelKeys())->update([
                    'is_contacted' => true, 'status' => Contact::STATUS_CONTACTED,
                    'status_updated_by' => $admin->id, 'status_updated_at' => now(),
                    'pending_copy_batch_id' => null,
                ]);
                DB::table('team_contact_claims')->where('batch_id', $batch->id)->update(['completed_at' => now()]);
                $batch->update(['status' => 'consumed', 'needs_review' => false, 'review_reason' => $reason]);
            } else {
                abort(422);
            }
            $event = ['hold' => 'admin_held', 'resume' => 'admin_resumed', 'cancel' => 'admin_cancelled', 'consume' => 'admin_consumed'][$action];
            app(CopyAuditService::class)->record($admin, $event, $batch, $reason, ['clipboard_success_verified' => false], from: $from);

            return $batch;
        }, 3);
    }
}
