<?php

namespace App\Http\Controllers\Leader;

use App\Http\Controllers\Controller;
use App\Models\ContactHistory;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ContactHistoryController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = auth()->user();
        $channel = $user->marketing_channel ?? User::MARKETING_CHANNEL_TOPLOKER;

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'archive_period' => ['nullable', 'string', 'max:7', 'regex:/^\d{4}-\d{2}$/'],
            'sub_leader_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'in:10,20,50,100'],
        ]);

        $q = isset($validated['q']) ? trim((string) $validated['q']) : null;
        $archivePeriod = $validated['archive_period'] ?? null;
        $subLeaderId = isset($validated['sub_leader_id']) ? (int) $validated['sub_leader_id'] : null;
        $perPage = (int) ($validated['per_page'] ?? 20);

        $query = ContactHistory::query()->withSharedStatus()
            ->with(['subLeader:id,name', 'inputBy:id,name', 'activities'])
            ->orderByDesc('archive_period')
            ->orderByDesc('id');

        $query->where('team_id', $user->stockTeamId() ?? 0);

        // Search by name or phone
        if ($q !== null && $q !== '') {
            $query->where(function (Builder $builder) use ($q): void {
                $builder
                    ->where('contact_name', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%")
                    ->orWhere('normalized_phone', 'like', "%{$q}%");
            });
        }

        // Filter by archive period
        if ($archivePeriod !== null && $archivePeriod !== '') {
            $query->where('archive_period', $archivePeriod);
        }

        // Filter by sub-leader
        if ($subLeaderId !== null && $subLeaderId > 0) {
            $query->where('sub_leader_id', $subLeaderId);
        }

        $histories = $query->paginate($perPage)->withQueryString();

        $subLeaders = User::where('role', User::ROLE_SUB_LEADER)
            ->where(fn ($q) => $q->whereHas('teams', fn ($q) => $q->where('teams.id', $user->stockTeamId() ?? 0))
                ->orWhere(fn ($q) => $q->whereDoesntHave('teams')->where('team_id', $user->stockTeamId() ?? 0)))
            ->orderBy('name')->get(['id', 'name']);
        $archivePeriods = ContactHistory::where('team_id', $user->stockTeamId() ?? 0)
            ->select('archive_period')
            ->distinct()
            ->orderByDesc('archive_period')
            ->pluck('archive_period');

        return view('leader.contact-histories.index', [
            'histories' => $histories,
            'subLeaders' => $subLeaders,
            'archivePeriods' => $archivePeriods,
            'isToploker' => true,
            'channelLabel' => $user->marketingChannelLabel(),
            'filters' => [
                'q' => $q,
                'archive_period' => $archivePeriod,
                'sub_leader_id' => $subLeaderId,
                'per_page' => $perPage,
            ],
        ]);
    }
}
