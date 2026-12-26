<?php

namespace App\Filament\Admin\Resources\Users\Pages;

use App\Filament\Admin\Resources\Users\UserResource;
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

            abort_unless(in_array($locked->role, [User::ROLE_LEADER, User::ROLE_SUB_LEADER], true), 403);

            $old = [
                'name' => $locked->name,
                'email' => $locked->email,
                'team_id' => $locked->team_id,
                'team_ids' => $locked->isSubLeader() ? $locked->inputTeamIds() : null,
                'marketing_channel' => $locked->marketing_channel,
                'leader_id' => $locked->leader_id,
                'is_active' => $locked->isActive(),
            ];

            // Keep role fixed via Superadmin edit to prevent privilege escalation.
            $data['role'] = $locked->role;
            $nextActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $locked->isActive();

            if ($locked->isSubLeader()) {
                $channel = $data['marketing_channel'] ?? $locked->effectiveMarketingChannel();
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
                $assignmentChanged = (int) ($data['team_id'] ?? 0) !== (int) ($locked->team_id ?? 0)
                    || ($data['marketing_channel'] ?? null) !== $locked->marketing_channel
                    || ! $nextActive;

                if ($assignmentChanged && ContactCopyBatch::where('user_id', $locked->id)->unresolved()->exists()) {
                    throw ValidationException::withMessages([
                        'data.team_id' => 'Selesaikan reservasi copy sebelum mengubah tim, channel, atau menonaktifkan Marketing Utama.',
                    ]);
                }
            }

            $locked->update($data);

            if ($locked->isSubLeader()) {
                $locked->teams()->sync($teamIds);
            }

            $new = [
                'name' => $locked->name,
                'email' => $locked->email,
                'team_id' => $locked->team_id,
                'team_ids' => $locked->isSubLeader() ? $locked->inputTeamIds() : null,
                'marketing_channel' => $locked->marketing_channel,
                'leader_id' => $locked->leader_id,
                'is_active' => $locked->isActive(),
            ];

            if ($old !== $new) {
                app(SystemAuditService::class)->record(
                    auth()->user(),
                    'user_assignment_updated',
                    $locked,
                    $locked->name,
                    $old,
                    $new
                );
            }

            return $locked;
        });
    }
}
