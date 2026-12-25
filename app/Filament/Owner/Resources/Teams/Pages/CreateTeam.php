<?php

namespace App\Filament\Owner\Resources\Teams\Pages;

use App\Filament\Owner\Resources\Teams\TeamResource;
use App\Services\SystemAuditService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateTeam extends CreateRecord
{
    protected static string $resource = TeamResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $team = static::getModel()::create($data);

        app(SystemAuditService::class)->record(
            auth()->user(),
            'team_created',
            $team,
            $team->name,
            null,
            ['name' => $team->name]
        );

        return $team;
    }
}
