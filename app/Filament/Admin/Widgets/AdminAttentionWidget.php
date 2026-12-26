<?php

namespace App\Filament\Admin\Widgets;

use App\Models\ContactCopyBatch;
use App\Models\NumberRequest;
use Filament\Widgets\Widget;

class AdminAttentionWidget extends Widget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.admin.widgets.attention-summary';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isSuperAdmin() && $user->isActive();
    }

    protected function getViewData(): array
    {
        return [
            'pendingRequests' => NumberRequest::query()
                ->with(['requester:id,name', 'requesterTeam:id,name', 'recipientTeam:id,name'])
                ->where('status', NumberRequest::STATUS_PENDING)
                ->latest()
                ->limit(10)
                ->get(),
            'attentionBatches' => ContactCopyBatch::query()
                ->with(['team:id,name'])
                ->withCount('items')
                ->where(fn ($q) => $q->unresolved()->orWhere('needs_review', true))
                ->orderBy('created_at')
                ->limit(10)
                ->get(),
        ];
    }
}
