<?php

namespace App\Filament\Admin\Resources\Teams\Pages;

use App\Filament\Admin\Resources\Teams\TeamResource;
use App\Services\SystemAuditService;
use Filament\Resources\Pages\CreateRecord;

class CreateTeam extends CreateRecord
{
    protected static string $resource = TeamResource::class;

    protected function afterCreate(): void
    {
        $team = $this->getRecord();

        app(SystemAuditService::class)->record(
            auth()->user(),
            'team_created',
            $team,
            $team->name,
            null,
            ['name' => $team->name]
        );
    }
}
