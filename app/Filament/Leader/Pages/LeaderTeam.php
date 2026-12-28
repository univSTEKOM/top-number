<?php

namespace App\Filament\Leader\Pages;

use App\Services\ContactFilter;
use App\Services\DashboardRecapService;
use Filament\Support\Icons\Heroicon;

class LeaderTeam extends LeaderPage
{
    protected static ?string $slug = 'tim';

    protected static ?string $title = 'Tim Saya';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.leader.pages.team';

    protected function getViewData(): array
    {
        $leader = $this->leader();
        $team = $leader->team()->firstOrFail();

        return [
            'team' => $team,
            'leaders' => $team->leaders()->orderBy('name')->get(),
            'assistants' => ContactFilter::assignedAssistants($team->id)->orderBy('name')->get(),
            'stock' => app(DashboardRecapService::class)->getLeaderStockStats($leader),
        ];
    }
}
