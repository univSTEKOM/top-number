<?php

namespace App\Filament\Owner\Resources\Users\Pages;

use App\Filament\Owner\Resources\Users\UserResource;
use App\Models\ContactCopyBatch;
use App\Models\User;
use App\Services\SystemAuditService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $rawState = $this->form->getRawState();
        $teamIds = array_values(array_unique(array_map('intval', (array) ($rawState['team_ids'] ?? []))));

        return DB::transaction(function () use ($record, $data, $teamIds): User {
            /** @var User $locked */
            $locked = User::whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            $old = [
                'name' => $locked->name,
                'email' => $locked->email,
                'role' => $locked->role,
                'team_id' => $locked->team_id,
                'team_ids' => $locked->isSubLeader() ? $locked->inputTeamIds() : null,
                'marketing_channel' => $locked->marketing_channel,
                'leader_id' => $locked->leader_id,
                'is_active' => $locked->isActive(),
            ];

            $nextRole = $data['role'] ?? $locked->role;
            $nextActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $locked->isActive();

            if ($locked->id === auth()->id() && ($nextRole !== User::ROLE_OWNER || ! $nextActive)) {
                throw ValidationException::withMessages([
                    'data.role' => 'Akun Owner yang sedang login tidak boleh menurunkan role atau menonaktifkan diri sendiri.',
                ]);
            }

            if ($nextRole === User::ROLE_SUB_LEADER) {
                $data['team_id'] = $teamIds[0] ?? $locked->team_id;
                if (($data['marketing_channel'] ?? null) !== User::MARKETING_CHANNEL_TOPMATCH) {
                    $data['leader_id'] = null;
                }
            } elseif ($nextRole === User::ROLE_LEADER) {
                $data['leader_id'] = null;
            } else {
                $data['team_id'] = null;
                $data['leader_id'] = null;
                $data['marketing_channel'] = null;
            }

            $assignmentChanged = $nextRole !== $locked->role
                || (int) ($data['team_id'] ?? 0) !== (int) ($locked->team_id ?? 0)
                || ($data['marketing_channel'] ?? null) !== $locked->marketing_channel
                || ! $nextActive;

            if ($locked->isLeader() && $assignmentChanged && ContactCopyBatch::where('user_id', $locked->id)->unresolved()->exists()) {
                throw ValidationException::withMessages([
                    'data.team_id' => 'Selesaikan reservasi copy sebelum mengubah tim, channel, role, atau status akun Marketing Utama.',
                ]);
            }

            $locked->update($data);

            if ($nextRole === User::ROLE_SUB_LEADER) {
                $locked->teams()->sync($teamIds);
            } else {
                $locked->teams()->detach();
            }

            $new = [
                'name' => $locked->name,
                'email' => $locked->email,
                'role' => $locked->role,
                'team_id' => $locked->team_id,
                'team_ids' => $locked->isSubLeader() ? $locked->inputTeamIds() : null,
                'marketing_channel' => $locked->marketing_channel,
                'leader_id' => $locked->leader_id,
                'is_active' => $locked->isActive(),
            ];

            app(SystemAuditService::class)->record(
                auth()->user(),
                'user_updated',
                $locked,
                $locked->name,
                $old,
                $new
            );

            return $locked;
        });
    }
}
