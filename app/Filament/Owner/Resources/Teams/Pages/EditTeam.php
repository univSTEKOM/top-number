<?php

namespace App\Filament\Owner\Resources\Teams\Pages;

use App\Filament\Owner\Resources\Teams\TeamResource;
use App\Models\Team;
use App\Services\SystemAuditService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditTeam extends EditRecord
{
    protected static string $resource = TeamResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data): Team {
            /** @var Team $locked */
            $locked = Team::whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $old = ['name' => $locked->name];

            $locked->update($data);

            app(SystemAuditService::class)->record(
                auth()->user(),
                'team_updated',
                $locked,
                $locked->name,
                $old,
                ['name' => $locked->name]
            );

            return $locked;
        });
    }
}
