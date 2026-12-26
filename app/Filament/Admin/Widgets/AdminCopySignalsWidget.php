<?php

namespace App\Filament\Admin\Widgets;

use App\Models\CopyBatchEvent;
use Filament\Widgets\Widget;

class AdminCopySignalsWidget extends Widget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.admin.widgets.copy-signals';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isSuperAdmin() && $user->isActive();
    }

    protected function getViewData(): array
    {
        $minutes = (int) config('contact_copy.monitor_window_minutes', 60);
        $window = now()->subMinutes($minutes);

        $signals = CopyBatchEvent::query()
            ->where('occurred_at', '>=', $window)
            ->whereIn('event', [
                'prepared',
                'copy_confirmed',
                'prepare_replayed',
                'attempt_replayed',
                'clipboard_failed',
                'cancelled',
                'cancel_review_required',
                'throttled',
                'complete_rejected',
                'cancel_rejected',
                'uncertain_reservation_held',
            ])
            ->select('actor_id', 'actor_name', 'event')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('actor_id', 'actor_name', 'event')
            ->orderByDesc('total')
            ->limit(25)
            ->get();

        return [
            'minutes' => $minutes,
            'signals' => $signals,
        ];
    }
}
