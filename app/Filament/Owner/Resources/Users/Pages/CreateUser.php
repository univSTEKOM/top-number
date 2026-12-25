<?php

namespace App\Filament\Owner\Resources\Users\Pages;

use App\Filament\Owner\Resources\Users\UserResource;
use App\Models\User;
use App\Services\SystemAuditService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $rawState = $this->form->getRawState();
        $teamIds = array_values(array_unique(array_map('intval', (array) ($rawState['team_ids'] ?? []))));

        return DB::transaction(function () use ($data, $teamIds): User {
            $role = $data['role'];

            if ($role === User::ROLE_SUB_LEADER) {
                $data['team_id'] = $teamIds[0] ?? null;
                if (($data['marketing_channel'] ?? null) !== User::MARKETING_CHANNEL_TOPMATCH) {
                    $data['leader_id'] = null;
                }
            } elseif ($role === User::ROLE_LEADER) {
                $data['leader_id'] = null;
            } else {
                $data['team_id'] = null;
                $data['leader_id'] = null;
                $data['marketing_channel'] = null;
            }

            /** @var User $user */
            $user = static::getModel()::create($data);

            if ($role === User::ROLE_SUB_LEADER && ! empty($teamIds)) {
                $user->teams()->sync($teamIds);
            }

            app(SystemAuditService::class)->record(
                auth()->user(),
                'user_created',
                $user,
                $user->name,
                null,
                [
                    'role' => $user->role,
                    'team_id' => $user->team_id,
                    'team_ids' => $role === User::ROLE_SUB_LEADER ? $teamIds : null,
                    'marketing_channel' => $user->marketing_channel,
                    'is_active' => $user->isActive(),
                ]
            );

            return $user;
        });
    }
}
