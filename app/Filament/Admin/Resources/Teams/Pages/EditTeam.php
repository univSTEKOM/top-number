<?php

namespace App\Filament\Admin\Resources\Teams\Pages;

use App\Filament\Admin\Resources\Teams\TeamResource;
use App\Models\Team;
use App\Services\SystemAuditService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditTeam extends EditRecord
{
    protected static string $resource = TeamResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Team $record */
        $old = ['name' => $record->name];

        $record->update($data);

        if ($old['name'] !== $record->name) {
            app(SystemAuditService::class)->record(
                auth()->user(),
                'team_updated',
                $record,
                $record->name,
                $old,
                ['name' => $record->name]
            );
        }

        return $record;
    }
}
