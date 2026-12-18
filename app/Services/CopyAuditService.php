<?php

namespace App\Services;

use App\Models\ContactCopyBatch;
use App\Models\CopyBatchEvent;
use App\Models\User;
use Illuminate\Support\Str;

class CopyAuditService
{
    public function record(User $actor, string $event, ?ContactCopyBatch $batch = null, ?string $reason = null, array $metadata = [], ?string $attemptId = null, ?string $from = null): void
    {
        if (app()->bound('request') && request()->route()) {
            $metadata['request'] = ['ip' => request()->ip(), 'route' => request()->route()->getName(), 'user_agent' => mb_substr((string) request()->userAgent(), 0, 512)];
        }
        CopyBatchEvent::create([
            'batch_id' => $batch?->id, 'attempt_id' => $attemptId,
            'actor_id' => $actor->id, 'actor_name' => $actor->name, 'actor_role' => $actor->role,
            'team_id' => $batch?->team_id ?? $actor->team_id,
            'marketing_channel' => $batch?->marketing_channel ?? $actor->marketing_channel,
            'event' => $event, 'reason' => $reason, 'metadata' => $metadata ?: null,
            'from_status' => $from, 'to_status' => $batch?->status, 'occurred_at' => now(),
        ]);
    }

    public function rejected(User $actor, string $event, ?string $batchId, string $reason, array $metadata = []): void
    {
        $batch = $batchId && Str::isUuid($batchId) ? ContactCopyBatch::find($batchId) : null;
        $this->record($actor, $event, $batch, $reason, $metadata);
    }

    public function recentCancellations(int $actorId): int
    {
        return CopyBatchEvent::where('actor_id', $actorId)->whereIn('event', ['cancelled', 'admin_cancelled'])
            ->where('occurred_at', '>=', now()->subMinutes(config('contact_copy.monitor_window_minutes')))->count();
    }
}
