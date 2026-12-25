<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['batch_id', 'attempt_id', 'actor_id', 'actor_name', 'actor_role', 'team_id', 'marketing_channel', 'event', 'from_status', 'to_status', 'reason', 'metadata', 'occurred_at'])]
class CopyBatchEvent extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['metadata' => 'array', 'occurred_at' => 'datetime'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ContactCopyBatch::class, 'batch_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_id');
    }
}
