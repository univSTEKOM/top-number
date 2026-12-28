<?php

namespace App\Http\Controllers\Leader;

use App\Http\Controllers\Controller;
use App\Models\ContactHistory;
use App\Services\ContactFilter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ContactHistoryController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        [$query, $filters] = ContactFilter::leaderArchive($request);

        $histories = $query->paginate($filters['per_page'])->withQueryString();

        $subLeaders = ContactFilter::assignedAssistants($user->stockTeamId() ?? 0)->orderBy('name')->get(['id', 'name']);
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
            'filters' => $filters,
        ]);
    }
}
