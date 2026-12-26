<?php

namespace App\Filament\Admin\Resources\Users\Pages;

use App\Filament\Admin\Resources\Users\UserResource;
use App\Models\User;
use App\Services\SystemAuditService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $rawState = $this->form->getRawState();
        $teamIds = array_values(array_unique(array_map('intval', (array) ($rawState['team_ids'] ?? []))));

        $role = $data['role'] ?? null;
        if (! in_array($role, [User::ROLE_LEADER, User::ROLE_SUB_LEADER], true)) {
            throw ValidationException::withMessages([
                'data.role' => 'Superadmin hanya dapat membuat akun Marketing Utama atau Asisten Marketing.',
            ]);
        }

        return DB::transaction(function () use ($data, $teamIds, $role): User {
            if ($role === User::ROLE_SUB_LEADER) {
                $channel = $data['marketing_channel'] ?? User::MARKETING_CHANNEL_TOPLOKER;
                if (! in_array($channel, [User::MARKETING_CHANNEL_TOPLOKER, User::MARKETING_CHANNEL_TOPMATCH], true)) {
                    throw ValidationException::withMessages([
                        'data.marketing_channel' => 'Asisten Marketing hanya mendukung channel Toploker atau Topmatch.',
                    ]);
                }
                if (empty($teamIds)) {
                    throw ValidationException::withMessages([
                        'data.team_ids' => 'Pilih minimal satu tim penugasan.',
                    ]);
                }
                $data['team_id'] = $teamIds[0];
                $data['leader_id'] = $channel === User::MARKETING_CHANNEL_TOPMATCH ? ($data['leader_id'] ?? null) : null;
            } else {
                $data['leader_id'] = null;
            }

            /** @var User $user */
            $user = static::getModel()::create($data);

            if ($role === User::ROLE_SUB_LEADER) {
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
                    'leader_id' => $user->leader_id,
                ]
            );

            return $user;
        });
    }
}
