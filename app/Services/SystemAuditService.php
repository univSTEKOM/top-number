<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class SystemAuditService
{
    public function record(
        ?User $actor,
        string $action,
        ?Model $target = null,
        ?string $targetLabel = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $reason = null
    ): void {
        if (! Schema::hasTable('audit_logs')) {
            return;
        }

        AuditLog::create([
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name,
            'actor_role' => $actor?->role,
            'action' => $action,
            'target_type' => $target ? class_basename($target) : null,
            'target_id' => $target?->getKey(),
            'target_label' => $targetLabel,
            'old_values' => $oldValues ?: null,
            'new_values' => $newValues ?: null,
            'reason' => $reason,
            'ip_address' => app()->bound('request') ? request()->ip() : null,
            'occurred_at' => now(),
        ]);
    }
}
