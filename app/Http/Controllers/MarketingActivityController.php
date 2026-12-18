<?php

namespace App\Http\Controllers;

use App\Models\MarketingActivity;
use App\Models\User;
use App\Services\ActivitySummaryService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MarketingActivityController extends Controller
{
    public function index(Request $request): View
    {
        return view('activities.index', [
            'activities' => $this->query($request)->orderByDesc('occurred_at')->orderByDesc('id')->paginate(50)->withQueryString(),
            'isAdmin' => $request->user()->isSuperAdmin(),
            'summaries' => app(ActivitySummaryService::class)->byAssignment($this->query($request)->confirmedCopies()),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $query = $this->query($request);

        return response()->streamDownload(function () use ($query, $request): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Tim ID', 'Marketing Utama (snapshot)', 'Channel', 'Nomor', 'Sumber', 'Status Tercatat', 'Waktu', 'Pelaku ID snapshot', 'Identitas historis'], escape: '');
            $query->orderBy('id')->chunkById(200, function ($activities) use ($handle, $request): void {
                foreach ($activities as $a) {
                    $phone = $request->user()->isSuperAdmin() || ((int) $a->user_id === (int) $request->user()->id && $a->source === 'clipboard_copy')
                        ? $a->phone : '****'.substr($a->phone, -4);
                    $row = [$a->team_id, $a->actor_name, $a->marketing_channel, $phone, $a->source, $a->is_contacted ? 'Sudah Dihubungi' : 'Belum Dihubungi', $a->occurred_at?->format('Y-m-d H:i:s'), $a->actor_id,
                        $a->actor_id !== null ? 'actor:'.$a->actor_id : ($a->user_id !== null ? 'actor:'.$a->user_id : 'activity:'.$a->id)];
                    fputcsv($handle, array_map(fn ($text) => preg_match('/^[=+@\-\t\r]/', (string) $text) ? "'".$text : $text, $row), escape: '');
                }
            });
            fclose($handle);
        }, 'aktivitas-marketing.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function query(Request $request)
    {
        $filters = $request->validate([
            'channel' => ['nullable', Rule::in(User::allMarketingChannels())],
            'source' => ['nullable', 'in:clipboard_copy,legacy_status,administrative_hold'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'user_id' => ['nullable', 'integer'],
            'team_id' => ['nullable', 'integer'],
        ]);
        $query = MarketingActivity::query();
        if (! $request->user()->isSuperAdmin()) {
            abort_unless($request->user()->isLeader() && $request->user()->hasValidMarketingAssignment(), 403);
            $query->where('team_id', $request->user()->stockTeamId() ?? 0);
        } elseif (! empty($filters['team_id'])) {
            $query->where('team_id', $filters['team_id']);
        }
        foreach (['channel' => 'marketing_channel', 'source' => 'source', 'user_id' => 'actor_id'] as $key => $column) {
            if (! empty($filters[$key])) {
                $query->where($column, $filters[$key]);
            }
        }
        if (! empty($filters['start_date'])) {
            $query->where('occurred_at', '>=', Carbon::parse($filters['start_date'])->startOfDay());
        }
        if (! empty($filters['end_date'])) {
            $query->where('occurred_at', '<=', Carbon::parse($filters['end_date'])->endOfDay());
        }

        return $query;
    }
}
