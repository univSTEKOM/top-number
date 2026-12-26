<?php

namespace App\Filament\Admin\Widgets;

use App\Models\User;
use App\Services\LeaderSummaryService;
use Filament\Widgets\Widget;

class AdminLeaderSummaryWidget extends Widget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.admin.widgets.leader-summary';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isSuperAdmin() && $user->isActive();
    }

    protected function getViewData(): array
    {
        $leaders = User::query()
            ->where('role', User::ROLE_LEADER)
            ->with('team:id,name')
            ->orderBy('id')
            ->get();

        $filters = ['period' => 'all', 'start_date' => null, 'end_date' => null];
        $uiFilters = ['q' => null, 'status' => 'all', 'per_page' => 20];

        app(LeaderSummaryService::class)->populateSummaries($leaders, $filters, $uiFilters);

        return [
            'leaders' => $leaders,
        ];
    }
}
